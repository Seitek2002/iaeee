// Сборка для хостинга iaeee.kg: npm run build:hosting
//
// 1. Статический экспорт в out/ без basePath (сайт живёт в корне домена) и
//    с рабочими формами: они шлют заявки в api/send.php.
// 2. Обход имён файлов предзагрузки (scripts/fix-export-prefetch.mjs).
// 3. server/send.php → out/api/send.php (PHP на хостинге есть).
// 4. Проверка: все ссылки на /uploads, /images и /_next из HTML ведут на
//    существующие файлы и нигде не осталось ссылок на старый WordPress.
//
// Результат — папка out/: её содержимое целиком заливается в корневую
// папку сайта на хостинге (по FTP или через файловый менеджер панели).
import { execSync } from "node:child_process";
import {
  copyFileSync,
  existsSync,
  mkdirSync,
  readFileSync,
  readdirSync,
  statSync,
  writeFileSync,
} from "node:fs";
import { join, relative, sep } from "node:path";

import { fixExportPrefetch } from "./fix-export-prefetch.mjs";

const root = process.cwd();
const out = join(root, "out");

console.log(
  "\n▸ Сборка для хостинга iaeee.kg (basePath пустой, формы включены)\n",
);
execSync("npx next build", {
  stdio: "inherit",
  shell: true,
  env: {
    ...process.env,
    STATIC_EXPORT: "true",
    NEXT_PUBLIC_BASE_PATH: "",
    NEXT_PUBLIC_FORM_ENDPOINT: "/api/send.php",
  },
});

console.log(`▸ Файлы предзагрузки: ${fixExportPrefetch(out)} сегментов`);

mkdirSync(join(out, "api"), { recursive: true });
copyFileSync(join(root, "server", "send.php"), join(out, "api", "send.php"));
console.log("▸ Обработчик форм: out/api/send.php");

// На хостинге за nginx стоит Apache: всё, чего nginx не нашёл сам, уходит
// к нему. Только ErrorDocument и mod_rewrite: их разрешает тот же
// AllowOverride, под которым работал .htaccess WordPress, так что ошибки 500
// не будет.
// - Старые ссылки на файлы WordPress ведут на те же файлы в /uploads.
// - /about без слеша: Apache сам строит кривой адрес http://iaeee.kg:443/about/,
//   поэтому перенаправляем раньше и явно на https.
const htaccess = `ErrorDocument 404 /404.html

<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule ^wp-content/uploads/(.+)$ https://%{HTTP_HOST}/uploads/$1 [R=301,L]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^(.*[^/])$ https://%{HTTP_HOST}/$1/ [R=301,L]
</IfModule>
`;
writeFileSync(join(out, ".htaccess"), htaccess);

// ---------- Проверка ссылок ----------

const walk = (dir) =>
  readdirSync(dir).flatMap((name) => {
    const full = join(dir, name);
    return statSync(full).isDirectory() ? walk(full) : [full];
  });

const files = walk(out);
const html = files.filter((f) => f.endsWith(".html"));
const missing = new Map();
const legacy = new Set();

for (const file of html) {
  const text = readFileSync(file, "utf8");
  for (const [, url] of text.matchAll(
    /(?:href|src)="(\/(?:uploads|images|_next)\/[^"#?]+)"/g,
  )) {
    let path;
    try {
      path = decodeURIComponent(url.replaceAll("&amp;", "&"));
    } catch {
      path = url;
    }
    if (!existsSync(join(out, path))) {
      missing.set(path, relative(out, file).split(sep).join("/"));
    }
  }
  for (const [url] of text.matchAll(
    /https?:\/\/(?:www\.)?(?:iaeee|icee)\.kg\/wp-content\/[^"\s<]+/g,
  )) {
    legacy.add(url);
  }
}

let size = 0;
for (const f of files) size += statSync(f).size;

if (missing.size || legacy.size) {
  for (const [path, page] of missing)
    console.error(`✗ Нет файла ${path} (ссылка на странице ${page})`);
  for (const url of legacy)
    console.error(`✗ Ссылка на старый WordPress: ${url}`);
  console.error("\nСборка не готова к заливке: исправьте ссылки выше.\n");
  process.exit(1);
}

console.log(
  `\n✓ Готово: out/ — ${files.length} файлов, ${(size / 1024 / 1024).toFixed(0)} МБ, ` +
    `${html.length} страниц, битых ссылок нет.` +
    "\n  Залейте содержимое out/ в корневую папку сайта на хостинге.\n",
);
