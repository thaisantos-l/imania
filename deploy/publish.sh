#!/usr/bin/env bash
set -euo pipefail
umask 077
fail() { echo "$1" >&2; exit 1; }

: "${SSH_HOST:?Configure SSH_HOST in the hml environment}"
: "${SSH_PORT:?Configure SSH_PORT in the hml environment}"
: "${SSH_USER:?Configure SSH_USER in the hml environment}"
: "${SSH_PRIVATE_KEY:?Configure SSH_PRIVATE_KEY in the hml environment}"
: "${SSH_KNOWN_HOSTS:?Configure verified SSH_KNOWN_HOSTS in the hml environment}"
: "${HML_PATH:?Configure HML_PATH in the hml environment}"
: "${GITHUB_SHA:?}"
: "${GITHUB_RUN_ID:?}"
: "${GITHUB_RUN_ATTEMPT:?}"
[[ "$SSH_HOST" =~ ^[a-zA-Z0-9][a-zA-Z0-9.-]*$ ]] || fail 'Invalid SSH_HOST'
[[ "$SSH_USER" =~ ^[a-zA-Z0-9_][a-zA-Z0-9_-]*$ ]] || fail 'Invalid SSH_USER'
[[ "$SSH_PORT" =~ ^[0-9]{1,5}$ ]] || fail 'Invalid SSH_PORT'
((10#$SSH_PORT > 0 && 10#$SSH_PORT < 65536)) || fail 'Invalid SSH_PORT'
[[ "$HML_PATH" =~ ^/home/[a-zA-Z0-9_./-]+$ && "$HML_PATH" != *..* ]] || fail 'Invalid HML_PATH'
[[ "$GITHUB_SHA" =~ ^[a-f0-9]{40}$ ]] || fail 'Invalid commit'
[[ "$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT" =~ ^[0-9]+-[0-9]+$ ]] || fail 'Invalid run ID'
release="$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT-$GITHUB_SHA"
scratch=$(mktemp -d)
trap 'rm -rf -- "$scratch"' EXIT
printf '%s\n' "$SSH_PRIVATE_KEY" > "$scratch/key"
printf '%s\n' "$SSH_KNOWN_HOSTS" > "$scratch/known_hosts"
unset SSH_PRIVATE_KEY SSH_KNOWN_HOSTS
ssh_options=(-i "$scratch/key" -p "$SSH_PORT" -o BatchMode=yes
  -o IdentitiesOnly=yes -o StrictHostKeyChecking=yes
  -o "UserKnownHostsFile=$scratch/known_hosts" -o ConnectTimeout=20
  -o ServerAliveInterval=15 -o ServerAliveCountMax=3)
remote="$SSH_USER@$SSH_HOST"
python3 deploy/package.py "$scratch/release.tar.gz" "$GITHUB_SHA"
# Paths and release identifiers are validated above before entering the remote shell.
# shellcheck disable=SC2029
ssh "${ssh_options[@]}" "$remote" \
  "umask 077; mkdir -p \"\$HOME/.imania-deploy-hml/incoming\"; cat > \"\$HOME/.imania-deploy-hml/incoming/$release.tar.gz\"" \
  < "$scratch/release.tar.gz"
# shellcheck disable=SC2029
ssh "${ssh_options[@]}" "$remote" \
  "bash -s -- '$HML_PATH' '$release' '$GITHUB_SHA'" < deploy/remote.sh
printf 'Published %s to https://hml.imania.com.br\n' "$GITHUB_SHA"
if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
  printf 'Published %s to https://hml.imania.com.br\n' "$GITHUB_SHA" >> "$GITHUB_STEP_SUMMARY"
fi
