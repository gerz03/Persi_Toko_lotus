import { readFileSync } from 'node:fs';
import { parseEnv } from 'node:util';
import { spawnSync } from 'node:child_process';

// Hanya untuk terminal lokal. Tidak pernah dijalankan oleh build Vercel.
const checking = process.argv[2] === '--check';
const file = process.argv[checking ? 3 : 2] || '.env.mysql';
try {
  const values = parseEnv(readFileSync(file, 'utf8'));
  const env = { ...process.env };
  for (const key of ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD',
    'DB_SSL_CA', 'LOTUS_PASS_PEMILIK', 'LOTUS_PASS_KASIR']) {
    env[key] = values[key] ?? '';
  }
  const script = checking ? 'scripts/check-cloud.php' : 'php/init.php';
  const result = spawnSync('php', [script, '--cloud'], { env, stdio: 'inherit' });
  if (result.error) throw result.error;
  process.exitCode = result.status ?? 1;
  if (!checking && result.status === 0) console.log('Skema MySQL Lotus siap.');
} catch (error) {
  console.error(error.path === file ? 'Salin .env.example ke .env.mysql lalu isi konfigurasi MySQL.' : error.message);
  process.exitCode = 1;
}
