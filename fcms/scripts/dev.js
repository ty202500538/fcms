import { spawn } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const npmCli = process.env.npm_execpath;

if (!npmCli) {
  throw new Error('Start development with `npm run dev` so npm can locate its CLI.');
}

const php = spawn('php', [
  '-S', '127.0.0.1:8001',
  '-t', path.join(root, 'php'),
  path.join(root, 'php', 'router.php'),
], { cwd: root, env: process.env, stdio: 'inherit' });
let client;
let shuttingDown = false;

const stop = (signal, exitCode) => {
  if (shuttingDown) return;
  shuttingDown = true;
  if (exitCode !== undefined) process.exitCode = exitCode;
  if (client && client.exitCode === null) client.kill(signal);
  if (php.exitCode === null) php.kill(signal);
};

process.on('SIGINT', () => stop('SIGINT'));
process.on('SIGTERM', () => stop('SIGTERM'));
php.on('error', error => {
  console.error(`Unable to start PHP: ${error.message}`);
  stop('SIGTERM', 1);
});

try {
  const deadline = Date.now() + 15000;
  let ready = false;
  while (Date.now() < deadline) {
    if (php.exitCode !== null) {
      throw new Error('The PHP API stopped before becoming ready. Check the API output above.');
    }

    try {
      await fetch('http://127.0.0.1:8001/api/health');
      ready = true;
      break;
    } catch {
      await new Promise(resolve => setTimeout(resolve, 250));
    }
  }

  if (!ready) {
    throw new Error('The PHP API did not start within 15 seconds.');
  }

  console.log('PHP API ready; starting the frontend.');
  client = spawn(process.execPath, [npmCli, 'run', 'dev'], {
    cwd: path.join(root, 'client'),
    env: process.env,
    stdio: 'inherit',
  });
  client.on('error', error => {
    console.error(`Unable to start the frontend: ${error.message}`);
    stop('SIGTERM', 1);
  });
  client.on('exit', code => stop('SIGTERM', code ?? 1));
  php.on('exit', code => {
    if (!shuttingDown) stop('SIGTERM', code ?? 1);
  });
} catch (error) {
  console.error(error.message);
  stop('SIGTERM', 1);
}
