// Captures the README screenshots from two running instances with sample data (see the README, "Sample data").
//   npm install --no-save playwright-core
//   node scripts/screenshots.mjs <english base URL> <finnish base URL>
// The sample data is written in the language of APP_LOCALE, so each language needs a fresh instance of its own with
// SEED_DEMO_DATA=true, one with APP_LOCALE=en and the other with APP_LOCALE=fi. The script imports a few made-up customers
// for the pictures of the import, so start the instances again with empty data before running it a second time.
// The pictures go to docs/screenshots/ (English) and docs/screenshots/fi/ (Finnish) with the same file names.
// Uses the locally installed Google Chrome (set BROWSER_CHANNEL=msedge for Microsoft Edge, or BROWSER_PATH for another).
import { chromium } from 'playwright-core';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';

const [enBase = 'http://localhost:8080', fiBase] = process.argv.slice(2);
const out = fileURLToPath(new URL('../docs/screenshots/', import.meta.url));
await mkdir(`${out}fi/`, { recursive: true });
const problems = [];

/** A customer list as a spreadsheet would save it: new customers, one that is here already and one with mistakes. */
const FILES = {
  en: ['customers-2025.csv', [
    'Customer no.;Company;VAT number;E-mail;Phone;Invoice address;Payment term;Contact person;Category;Our own code',
    '2001;Riverside Bakery Ltd;0000011-5;bakery@example.com;040 000 1101;"Mill Road 3\n33100 Tampere";14 days;Ella Baker;Businesses;A17',
    '1002;Numeropaja Accounting Ltd;0000002-7;numeropaja@example.org;040 000 0201;;21 days;Mikko Heikkinen;Businesses;A02',
    '2002;Harbour View Housing Company;0000012-3;;040 000 1201;"Harbour Street 8\n48100 Kotka";30 days;Peter Manager;Housing companies;B03',
    '2003;Sunny Side Dental;1234567-8;sunnyside(at)example.com;040 000 1301;;14 days;;Dentists;',
    '2004;Greta Sample;;greta.sample@example.net;040 000 1401;"Lake Road 5\n15110 Lahti";7 days;;Households;C11',
  ]],
  fi: ['asiakkaat-2025.csv', [
    'Asiakasnro;Yritys;Y-tunnus;Sähköposti;Puhelin;Laskutusosoite;Maksuehto;Yhteyshenkilö;Ryhmä;Oma koodi',
    '2001;Jokirannan Leipomo Oy;0000011-5;leipomo@example.com;040 000 1101;"Myllytie 3\n33100 Tampere";14 pv;Ella Leipuri;Yritykset;A17',
    '1002;Tilitoimisto Numeropaja Oy;0000002-7;numeropaja@example.org;040 000 0201;;21 pv;Mikko Heikkinen;Yritykset;A02',
    '2002;Asunto Oy Satamanranta;0000012-3;;040 000 1201;"Satamakatu 8\n48100 Kotka";30 pv;Pekka Isännöitsijä;Taloyhtiöt;B03',
    '2003;Hammaslääkärit Aurinkopuoli;1234567-8;aurinkopuoli(at)example.com;040 000 1301;;14 pv;;Hammaslääkärit;',
    '2004;Greta Esimerkki;;greta.esimerkki@example.net;040 000 1401;"Järvitie 5\n15110 Lahti";7 pv;;Kotitaloudet;C11',
  ]],
};
const HOUSING = { en: 'Koivurinne Housing Company', fi: 'Asunto Oy Koivurinne' };

// The browser's language decides the format of the date fields, so each language has its own browser.
async function instance(base, language) {
  const browser = await chromium.launch({
    ...(process.env.BROWSER_PATH ? { executablePath: process.env.BROWSER_PATH } : { channel: process.env.BROWSER_CHANNEL ?? 'chrome' }),
    args: [language === 'fi' ? '--lang=fi-FI' : '--lang=en-GB'],
  });
  const dir = language === 'fi' ? 'fi/' : '';

  async function session(options = {}) {
    const context = await browser.newContext({ viewport: { width: 1360, height: 850 }, locale: language === 'fi' ? 'fi-FI' : 'en-GB', ...options });
    const page = await context.newPage();
    page.on('console', (m) => { if (m.type() === 'error' || m.type() === 'warning') problems.push(`[${language}] console ${m.type()}: ${m.text()}`); });
    page.on('pageerror', (e) => problems.push(`[${language}] page error: ${e.message}`));
    page.on('response', (r) => { if (r.status() >= 400) problems.push(`[${language}] HTTP ${r.status()} ${r.url()}`); });
    page.on('dialog', (d) => d.accept());
    await page.goto(`${base}/login`);
    await page.fill('#f-email', 'admin@example.com');
    await page.fill('#f-password', 'demo-password');
    await go(page, () => page.click('form[action$="/login"] button[type=submit]'));
    return page;
  }
  const go = (page, action) => Promise.all([page.waitForEvent('framenavigated'), action()]).then(() => page.waitForLoadState('networkidle'));
  async function save(page, name, fullPage = true) {
    // A page that is wider than the window would scroll sideways.
    const wide = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    if (wide > 0) problems.push(`[${language}] ${name} is ${wide} px too wide`);
    await page.screenshot({ path: `${out}${dir}${name}.png`, fullPage });
    console.log('saved', `${dir}${name}.png`);
  }
  async function shot(page, path, name, fullPage = true) {
    await page.goto(`${base}${path}`);
    await page.waitForLoadState('networkidle');
    await save(page, name, fullPage);
  }

  const page = await session();
  await shot(page, '/', 'dashboard');
  await shot(page, '/customers', 'customers');
  const housing = new URL(await page.getByRole('link', { name: HOUSING[language], exact: true }).first().getAttribute('href')).pathname;
  await shot(page, housing, 'customer');
  await shot(page, '/customers/create', 'customer-form');
  await page.goto(`${base}/duplicates`);
  await go(page, () => page.locator('a[href*="/merge/"]').first().click());
  await save(page, 'merge');
  await shot(page, '/project-references', 'project-references');
  await shot(page, '/admin/audit', 'audit', false);

  const [name, lines] = FILES[language];
  await page.goto(`${base}/imports`);
  await page.setInputFiles('#f-csv', { name, mimeType: 'text/csv', buffer: Buffer.from(lines.join('\r\n')) });
  await go(page, () => page.click('form[action$="/imports/csv"] button[type=submit]'));
  await save(page, 'import-columns');
  await go(page, () => page.click('main form[action$="/columns"] button[type=submit]'));
  await save(page, 'import-preview');
  await go(page, () => page.click('main button[name="continue"]'));
  await go(page, () => page.click('main form[action$="/run"] button[type=submit]'));
  await save(page, 'import-result');

  const dark = await session({ colorScheme: 'dark' });
  await shot(dark, housing, 'customer-dark');
  const phone = await session({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
  await shot(phone, housing, 'customer-phone', false);
  await browser.close();
}

await instance(enBase, 'en');
if (fiBase) await instance(fiBase, 'fi');

if (problems.length) {
  console.error(problems.join('\n'));
  process.exitCode = 1;
}
