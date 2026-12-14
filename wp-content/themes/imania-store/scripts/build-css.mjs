import { spawnSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

// Pin the compiler independently of the legacy starter-theme tooling.
const cwd = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const sources = ['main', 'conta', 'single-product', 'cart', 'checkout',
  '_header-footer', '_home', '_product-section'];
const watch = process.argv.includes('--watch');
const styles = watch ? ['expanded'] : ['expanded', 'compressed'];

for (const style of styles) {
  const suffix = style === 'compressed' ? '.min.css' : '.css';
  const mappings = sources.map(name => `assets/css/${name}.scss:assets/css/${name}${suffix}`);
  const result = spawnSync(process.platform === 'win32' ? 'npx.cmd' : 'npx', [
    '--yes', '--package=sass@1.77.8', 'sass', '--no-source-map', '--no-error-css',
    `--style=${style}`, ...(watch ? ['--watch'] : []), ...mappings,
  ], { cwd, stdio: 'inherit' });
  if (result.error) throw result.error;
  if (result.status !== 0) process.exit(result.status ?? 1);
}
