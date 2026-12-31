const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const assets = [
  ['bootstrap/dist/css/bootstrap.min.css', 'bootstrap/css/bootstrap.min.css'],
  ['bootstrap/dist/js/bootstrap.bundle.min.js', 'bootstrap/js/bootstrap.bundle.min.js'],
  ['jquery/dist/jquery.min.js', 'jquery/jquery.min.js'],
  ['chart.js/dist/chart.umd.js', 'chartjs/chart.umd.js'],
  ['gsap/dist/gsap.min.js', 'gsap/gsap.min.js'],
];

for (const [source, destination] of assets) {
  const target = path.join(root, 'public', 'assets', 'vendor', destination);
  fs.mkdirSync(path.dirname(target), { recursive: true });
  fs.copyFileSync(path.join(root, 'node_modules', source), target);
  console.log(`Copied ${destination}`);
}
