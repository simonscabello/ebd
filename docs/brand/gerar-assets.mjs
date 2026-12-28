import { chromium } from 'playwright';
import { copyFileSync, readFileSync, writeFileSync } from 'fs';
const root = '/home/scabello/projetos/ebd';
const read = (p) => readFileSync(`${root}/${p}`, 'utf8');
const lora = `${root}/node_modules/@fontsource-variable/lora/files/lora-latin-wght-normal.woff2`;
const geist = `${root}/node_modules/@fontsource-variable/geist/files/geist-latin-wght-normal.woff2`;
const b = await chromium.launch();
async function shot(html, w, h, out, transparent = false) {
    const p = await b.newPage({ viewport: { width: w, height: h } });
    await p.setContent(
        `<style>@font-face{font-family:Lora;font-weight:400 700;src:url(data:font/woff2;base64,${readFileSync(lora).toString('base64')})}@font-face{font-family:Geist;font-weight:100 900;src:url(data:font/woff2;base64,${readFileSync(geist).toString('base64')})}html,body{margin:0;width:${w}px;height:${h}px;overflow:hidden;${transparent ? 'background:transparent' : ''}}svg{display:block}</style>${html}`,
        { waitUntil: 'load' },
    );
    await p.evaluate(() => document.fonts.ready);
    await p.screenshot({ path: `${root}/${out}`, omitBackground: transparent });
    await p.close();
}
const sized = (svg, w, h) =>
    svg.replace('<svg ', `<svg width="${w}" height="${h}" `);
const appIconSquare = read('public/icons/didache-icon.svg').replace(
    'rx="23"',
    'rx="0"',
);
await shot(
    sized(read('public/icons/didache-icon.svg'), 192, 192),
    192,
    192,
    'public/icons/didache-192.png',
    true,
);
await shot(
    sized(read('public/icons/didache-icon.svg'), 512, 512),
    512,
    512,
    'public/icons/didache-512.png',
    true,
);
await shot(
    sized(read('public/brand/icone-maskable.svg'), 512, 512),
    512,
    512,
    'public/icons/didache-maskable-512.png',
);
await shot(
    sized(appIconSquare, 180, 180),
    180,
    180,
    'public/apple-touch-icon-didache.png',
);
await shot(
    sized(read('public/favicon.svg'), 32, 32),
    32,
    32,
    'public/brand/favicon-32.png',
    true,
);
await shot(
    sized(read('public/favicon.svg'), 16, 16),
    16,
    16,
    'public/brand/favicon-16.png',
    true,
);
await shot(
    `<div style="color:#fff">${sized(read('public/brand/simbolo-mono.svg'), 96, 96)}</div>`,
    96,
    96,
    'public/icons/didache-badge-96.png',
    true,
);
// Open Graph 1200x630: papel, ícone, nome (acento na cor da cauda) e assinatura.
await shot(
    `<style>.nome{position:relative;font:600 138px/1 Lora;letter-spacing:-3px;color:#b9623c}.nome span{position:absolute;left:0;top:0;color:#1F2B23}</style>
  <div style="width:1200px;height:630px;background:#fbf9f5;display:flex;align-items:center;justify-content:center;gap:56px">
  ${sized(read('public/icons/didache-icon.svg'), 280, 280)}
  <div><div class="nome">Didaché<span>Didache</span></div>
  <div style="font:500 25px Geist;letter-spacing:5px;color:#6b645a;margin-top:26px;text-transform:uppercase">Ensino bíblico em comunidade</div></div></div>`,
    1200,
    630,
    'public/brand/og-didache.png',
);
// Cabeçalho dos e-mails (2x de 40×40); o Gmail não mostra SVG.
await shot(
    sized(read('public/icons/didache-icon.svg'), 80, 80),
    80,
    80,
    'public/brand/email-simbolo.png',
    true,
);
await b.close();

// favicon.ico: os PNGs de 16 e 32 num contêiner ICO.
const pngs = [16, 32].map((size) => ({
    size,
    data: readFileSync(`${root}/public/brand/favicon-${size}.png`),
}));
let offset = 6 + 16 * pngs.length;
const header = Buffer.alloc(offset);
header.writeUInt16LE(1, 2);
header.writeUInt16LE(pngs.length, 4);
pngs.forEach(({ size, data }, i) => {
    const at = 6 + 16 * i;
    header.writeUInt8(size, at);
    header.writeUInt8(size, at + 1);
    header.writeUInt16LE(1, at + 4);
    header.writeUInt16LE(32, at + 6);
    header.writeUInt32LE(data.length, at + 8);
    header.writeUInt32LE(offset, at + 12);
    offset += data.length;
});
writeFileSync(
    `${root}/public/favicon.ico`,
    Buffer.concat([header, ...pngs.map(({ data }) => data)]),
);

// Os nomes antigos ficam como cópias dos novos, para aparelhos que ainda
// pedirem o endereço antigo.
for (const [from, to] of [
    ['icons/didache-icon.svg', 'icons/icon.svg'],
    ['icons/didache-192.png', 'icons/icon-192.png'],
    ['icons/didache-512.png', 'icons/icon-512.png'],
    ['icons/didache-maskable-512.png', 'icons/maskable-512.png'],
    ['icons/didache-badge-96.png', 'icons/badge-96.png'],
    ['apple-touch-icon-didache.png', 'apple-touch-icon.png'],
]) {
    copyFileSync(`${root}/public/${from}`, `${root}/public/${to}`);
}
console.log('ok');
