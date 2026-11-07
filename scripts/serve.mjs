// Starts PHP's built-in web server for local development.
// Finds php on PATH (or PHP_BINARY) and enables the extensions the app needs,
// so no changes to the global php.ini are required.
import { spawn, spawnSync } from 'node:child_process';
import { existsSync, readdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const port = process.env.PORT || '8080';

// winget installs PHP under %LOCALAPPDATA%\Microsoft\WinGet\Packages; a shell
// opened before the install won't have it on PATH yet.
function wingetPhp() {
  const base = process.env.LOCALAPPDATA && join(process.env.LOCALAPPDATA, 'Microsoft', 'WinGet', 'Packages');
  if (!base || !existsSync(base)) return '';
  const dir = readdirSync(base).find((d) => d.startsWith('PHP.PHP.'));
  const exe = dir && join(base, dir, 'php.exe');
  return exe && existsSync(exe) ? exe : '';
}

function findPhp() {
  if (process.env.PHP_BINARY) return process.env.PHP_BINARY;
  const which = spawnSync(process.platform === 'win32' ? 'where' : 'which', ['php'], { encoding: 'utf8' });
  const first = which.stdout?.split(/\r?\n/).find(Boolean) || wingetPhp();
  if (!first) {
    console.error('PHP not found. Install PHP 8.1+ or set PHP_BINARY to the php executable.');
    process.exit(1);
  }
  return first.trim();
}

const php = findPhp();
const extDir = join(dirname(php), 'ext');
const args = [
  '-d', `extension_dir=${extDir}`,
  '-d', 'extension=pdo_sqlite',
  '-d', 'extension=mbstring',
  '-d', 'extension=fileinfo',
  '-d', 'upload_max_filesize=10M',
  '-d', 'post_max_size=12M',
  ...process.argv.slice(2),
];

const isScript = process.argv.length > 2;
const child = spawn(php, isScript ? args : [...args, '-S', `127.0.0.1:${port}`, '-t', 'public', 'router.php'], {
  cwd: root,
  stdio: 'inherit',
});
if (!isScript) console.log(`VMS running at http://127.0.0.1:${port}`);
child.on('exit', (code) => process.exit(code ?? 0));
