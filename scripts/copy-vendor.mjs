// Copies the browser builds of front-end libraries from node_modules into
// public/vendor, so the app runs as plain <script>/<link> tags with no bundler.
import { cpSync, existsSync, mkdirSync, rmSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const nm = (p) => join(root, 'node_modules', p);
const out = (p) => join(root, 'public', 'vendor', p);

const FILES = [
  ['jquery/dist/jquery.min.js', 'jquery/jquery.min.js'],
  ['datatables.net/js/dataTables.min.js', 'datatables/dataTables.min.js'],
  ['datatables.net-dt/css/dataTables.dataTables.min.css', 'datatables/dataTables.dataTables.min.css'],
  ['datatables.net-buttons/js/dataTables.buttons.min.js', 'datatables/dataTables.buttons.min.js'],
  ['datatables.net-buttons/js/buttons.html5.min.js', 'datatables/buttons.html5.min.js'],
  ['datatables.net-buttons/js/buttons.colVis.min.js', 'datatables/buttons.colVis.min.js'],
  ['datatables.net-buttons-dt/css/buttons.dataTables.min.css', 'datatables/buttons.dataTables.min.css'],
  ['datatables.net-responsive/js/dataTables.responsive.min.js', 'datatables/dataTables.responsive.min.js'],
  ['datatables.net-responsive-dt/css/responsive.dataTables.min.css', 'datatables/responsive.dataTables.min.css'],
  ['jszip/dist/jszip.min.js', 'jszip/jszip.min.js'],
  ['chart.js/dist/chart.umd.min.js', 'chartjs/chart.umd.min.js'],
  ['dropzone/dist/dropzone-min.js', 'dropzone/dropzone-min.js'],
  ['dropzone/dist/dropzone.css', 'dropzone/dropzone.css'],
  ['smart-webcomponents-community/source/styles/smart.default.css', 'smart/smart.default.css'],
];

const SMART_MODULES = ['button', 'tabs', 'dropdownlist', 'window', 'toast'];

rmSync(out(''), { recursive: true, force: true });
let missing = 0;
const copy = (from, to) => {
  if (!existsSync(nm(from))) {
    console.error(`missing: ${from}`);
    missing++;
    return;
  }
  mkdirSync(dirname(out(to)), { recursive: true });
  cpSync(nm(from), out(to), { recursive: true });
};

FILES.forEach(([from, to]) => copy(from, to));
SMART_MODULES.forEach((m) =>
  copy(`smart-webcomponents-community/source/modules/smart.${m}.js`, `smart/smart.${m}.js`),
);
// Smart UI loads its fonts relative to the stylesheet.
copy('smart-webcomponents-community/source/styles/font', 'smart/font');

if (missing) process.exit(1);
console.log('vendor files copied to public/vendor');
