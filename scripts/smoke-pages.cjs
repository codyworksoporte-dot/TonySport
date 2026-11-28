const { chromium } = require('@playwright/test');

(async () => {
  const browser = await chromium.launch({channel:'chrome',headless:true});
  try {
  const page = await browser.newPage({viewport:{width:1280,height:900},reducedMotion:'reduce'});
  await page.addInitScript(()=>sessionStorage.setItem('tony:inicio:carteles:v3','[]'));
  const stackcp = process.env.TONY_STACKCP === 'true';
  const port = Number(process.env.TONY_PREVIEW_PORT || (stackcp ? 4174 : 4173));
  const origin = `http://127.0.0.1:${port}`;
  const base = origin + (stackcp ? '' : '/TonySport');
  const failures = [];
  page.on('pageerror', error => failures.push(`JS: ${error.message}`));
  page.on('response', response => {
    if (response.url().startsWith(origin + '/') && response.status() >= 400) failures.push(`${response.status()}: ${response.url()}`);
  });
  for (const route of ['/', '/producto/', '/carrito/', '/configurador/', '/configurador/archivo/', '/tony-news/', '/colecciones/disenos-del-mundial-2026/', '/producto/futbol/']) {
    const response = await page.goto(`${base}${route}`, {waitUntil:'domcontentloaded'});
    if (response?.status() !== 200) failures.push(`Ruta ${route} no abrió correctamente`);
    await page.locator('main h1').first().waitFor({state:'attached'});
    const brokenLinks = await page.locator('a[href^="/"]').evaluateAll((links, atRoot) => links.map(link => link.getAttribute('href')).filter(href =>
      href && !href.startsWith('//') && (atRoot ? /^\/TonySport(?:\/|$)/.test(href) : !href.startsWith('/TonySport/'))), stackcp);
    if (brokenLinks.length) failures.push(`Enlaces fuera del sitio en ${route}: ${brokenLinks.join(', ')}`);
  }
  await page.goto(`${base}/`, {waitUntil:'domcontentloaded'});
  await page.getByRole('region',{name:'Escoge tu disciplina deportiva'}).getByRole('link',{name:'Ver todas las disciplinas',exact:true}).first().click();
  await page.waitForURL(`${base}/producto/`);
  await page.goto(`${base}/configurador/`, {waitUntil:'domcontentloaded'});
  await page.getByRole('link',{name:/Abrir un borrador del editor anterior/}).click();
  await page.waitForURL(`${base}/configurador/archivo/`);
  await page.getByRole('heading',{name:/VÍSTELO A TU MANERA/}).waitFor();
  if (failures.length) throw new Error(failures.join('\n'));
  console.log(`${stackcp ? 'StackCP' : 'GitHub Pages'}: accesos directos, recursos y navegación de cliente verificados en Chrome.`);
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
