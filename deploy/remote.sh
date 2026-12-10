#!/usr/bin/env bash
# Runs on the cPanel server. No WordPress database commands are used during deploys.
set -euo pipefail
umask 077
fail() { echo "$1" >&2; exit 1; }
root=${1:?WordPress directory required}
release=${2:?Release identifier required}
commit=${3:?Commit SHA required}
[[ "$release" =~ ^[0-9]+-[0-9]+-[a-f0-9]{40}$ ]] || fail 'Invalid release ID'
[[ "$commit" =~ ^[a-f0-9]{40}$ && "$release" == *-"$commit" ]] || fail 'Invalid commit'
for tool in cp mv tar curl flock; do command -v "$tool" >/dev/null; done
root=$(cd -- "$root" && pwd -P)
state="$HOME/.imania-deploy-hml"
[[ -f "$state/target" && ! -L "$state" && ! -L "$state/target" ]] || fail 'Missing safe target authorization'
[[ "$(cat "$state/target")" == "$root" ]] || fail 'Unauthorized target'
[[ "$root" != / && "$root" != "$HOME" && -f "$root/wp-config.php" ]] || fail 'Invalid WordPress root'
[[ -d "$root/wp-admin" && -d "$root/wp-includes" ]] || fail 'WordPress is not initialized'
[[ "$state" != "$root/"* ]] || fail 'Deployment state must be outside the document root'
components=(wp-content/themes/imania-store wp-content/plugins/imania-pricing-engine)
for component in "${components[@]}"; do
  [[ -d "$root/$component" && "$(cd -- "$root/$component" && pwd -P)" == "$root/$component" ]] || fail 'Missing or symlinked component'
done
exec 9> "$state/deploy.lock"
flock -n 9 || { echo 'Another deployment holds the HML lock' >&2; exit 1; }
archive="$state/incoming/$release.tar.gz"
work="$state/releases/$release"
backup="$state/backups/$release"
[[ -f "$archive" && ! -e "$work" && ! -e "$backup" ]] || fail 'Missing archive or reused release ID'
mkdir -p "$work" "$backup"
changed=false
rollback_status=0
cleanup() {
  status=$?
  trap - EXIT INT TERM HUP
  if [[ "$changed" == true && "$status" != 0 ]]; then
    echo 'Deployment failed; restoring both components.' >&2
    rollback_status=0
    for component in "${components[@]}"; do
      if [[ -d "$work/previous/$component" ]]; then
        if [[ -e "$root/$component" ]]; then
          mv -- "$root/$component" "$work/failed/$component" || { rollback_status=1; continue; }
        fi
        mv -- "$work/previous/$component" "$root/$component" || rollback_status=1
      fi
    done
    if [[ "$rollback_status" == 0 ]]; then
      echo 'Previous files restored. Database and uploads were not modified.' >&2
    else
      echo "AUTOMATIC RESTORE FAILED. Recover from $backup before deploying again." >&2
    fi
  fi
  if [[ "$rollback_status" == 0 ]]; then rm -rf -- "$work"; fi
  rm -f -- "$archive"
  exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM HUP
# Reject unexpected paths, traversal and links before extraction.
tar -tzf "$archive" > "$work/members"
while IFS= read -r member; do
  [[ "$member" != /* && "$member" != *../* && "$member" != *'/..' ]] || fail 'Archive path traversal'
  case "$member" in
    wp-content/themes/imania-store/*|wp-content/plugins/imania-pricing-engine/*) ;;
    *) echo "Unexpected archive member: $member" >&2; exit 1 ;;
  esac
done < "$work/members"
if tar -tvzf "$archive" | LC_ALL=C grep -E '^[^d-]' >/dev/null; then
  echo 'Only regular files and directories are permitted' >&2; exit 1
fi
mkdir "$work/files"
tar -xzf "$archive" -C "$work/files" --no-same-owner
[[ -f "$work/files/${components[0]}/style.css" ]] || fail 'Missing theme stylesheet'
[[ -f "$work/files/${components[0]}/functions.php" ]] || fail 'Missing theme entrypoint'
[[ -f "$work/files/${components[1]}/imania-pricing-engine.php" ]] || fail 'Missing plugin entrypoint'
[[ "$(cat "$work/files/${components[0]}/deploy-version.txt")" == "$commit" ]] || fail 'Release SHA mismatch'
# The deploy user uses a private umask; web-facing files must remain readable.
find "$work/files" -type d -exec chmod 755 {} +
find "$work/files" -type f -exec chmod 644 {} +
for component in "${components[@]}"; do
  mkdir -p "$backup/$(dirname "$component")" "$work/previous/$(dirname "$component")" "$work/failed/$(dirname "$component")"
  cp -a "$root/$component" "$backup/$component"
done
if [[ -f "$state/current" ]]; then cp "$state/current" "$backup/previous-release"; fi
changed=true
for component in "${components[@]}"; do
  mv -- "$root/$component" "$work/previous/$component"
  mv -- "$work/files/$component" "$root/$component"
done
healthy=false
for attempt in 1 2 3; do
  # No redirects: a redirect to production must never count as a healthy HML.
  marker=$(curl --silent --show-error --fail --max-time 30 \
    "https://hml.imania.com.br/wp-content/themes/imania-store/deploy-version.txt?release=$release") || marker=''
  home_status=$(curl --silent --show-error --output /dev/null --write-out '%{http_code}' --max-time 30 \
    "https://hml.imania.com.br/?deploy_check=$release") || home_status=000
  login_status=$(curl --silent --show-error --output /dev/null --write-out '%{http_code}' --max-time 30 \
    "https://hml.imania.com.br/wp-login.php?deploy_check=$release") || login_status=000
  if [[ "$marker" == "$commit" && "$home_status" == 200 && "$login_status" == 200 ]]; then
    healthy=true; break
  fi
  if [[ "$attempt" != 3 ]]; then sleep 5; fi
done
[[ "$healthy" == true ]] || { echo 'HML health check failed' >&2; exit 1; }
printf '%s\n' "$commit" > "$state/current.tmp"
mv "$state/current.tmp" "$state/current"
changed=false
printf 'Healthy release: %s; backup: %s\n' "$commit" "$backup"
