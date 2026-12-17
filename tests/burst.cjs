const { spawn, execFileSync } = require('node:child_process');
const args = [__dirname + '/burst.php', process.argv[2]];
async function run(i, pwd) {
  const child = spawn('php', [...args, String(i)]);
  let data = '';
  child.stdout.on('data', (b) => (data += b));
  child.stderr.pipe(process.stderr);
  child.stdin.end(pwd);
  return new Promise((resolve, reject) =>
    child.on('close', (n) => (n ? reject(Error('fixture failure ' + n)) : resolve(JSON.parse(data)))),
  );
}
(async () => {
  for (const [exam, profile, n] of [
    [0, 0, 1],
    [0, 1, 1],
    [0, 1, 6],
    [1, 1, 6],
  ]) {
    const pwd = execFileSync('php', [...args, 'prepare', String(exam), String(profile)]);
    let samples = [];
    for (let i = 0; i < (n === 1 ? 10 : 3); i++)
      samples.push(...(await Promise.all(Array.from({ length: n }, (_, j) => run(j + 1, pwd)))));
    const result = { exam, profile, concurrency: n, count: samples.length };
    for (const k of Object.keys(samples[0])) {
      const a = samples.map((r) => r[k]).sort((x, y) => x - y);
      result[k] = [
        a.reduce((s, x) => s + x, 0) / a.length,
        ...[0.5, 0.95, 0.99, 1].map((p) => a[Math.ceil(a.length * p) - 1]),
      ].map((x) => Math.round(x * 100) / 100);
    }
    console.log(JSON.stringify(result));
  }
})();
