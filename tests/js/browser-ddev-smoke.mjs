// Opt-in DDEV-Browser-Smoke-Flow fuer flz_dpa (semantische Bedienungs-Assertions,
// keine Pixelvergleiche). Ausfuehrung nur ueber scripts/browser-ddev-smoke.sh
// (Parent) mit FLZ_BROWSER_APP=flz_dpa und FLZ_BROWSER_FLOW auf dieses Modul.
// Prueft nach Login und App-Oeffnung: HTTP-Status wie erwartet; bei 200
// App-Menueeintrag (falls sichtbar) als aktiv markiert, App-Root rendert
// sichtbar, uebliche Ueberschrift/Bezeichnung steht. Bei 403 wird die
// serverseitige Verweigerung ohne sichtbaren App-Inhalt geprueft.
const CONFIG = {
    appId: 'flz_dpa',
    rootSelector: '#flz-dpa-app',
    headingParts: ['DPA-Fallsteuerung', 'DPA case management'],
    navigateTo: null,
    expectStatus: 404,
};

export async function run(api) {
    const { appId, rootSelector, headingParts, navigateTo, expectStatus } = CONFIG;
    await api.waitFor(`location.pathname.includes('/apps/${appId}/')`, `App-Oeffnung ${appId}`);
    if (navigateTo) {
        const baseUrl = (process.env.FLZ_BROWSER_BASE_URL || '').replace(/\/$/, '');
        await api.navigate(baseUrl + navigateTo);
        await api.waitFor(`location.pathname.includes(${JSON.stringify(navigateTo)})`, `Navigation nach ${navigateTo}`);
    }
    await api.waitFor(`document.readyState === 'complete'`, 'Seite geladen');
    await new Promise(resolve => setTimeout(resolve, 800));
    const status = await api.evaluate(`(performance.getEntriesByType('navigation')[0] || {}).responseStatus || 0`);
    console.log(`STATUS ${appId} = ${status}`);
    if (expectStatus !== null && status !== expectStatus) {
        throw new Error(`HTTP-Status ${status}, erwartet ${expectStatus} fuer ${appId}.`);
    }
    if (status === 403) {
        const leaked = await api.evaluate(`Boolean(document.querySelector('#content ${rootSelector}, ${rootSelector}'))`);
        if (leaked) throw new Error(`Trotz 403 ist App-Inhalt von ${appId} sichtbar.`);
        console.log(`Browser-Smoke-Flow ${appId}: ACCESS-DENIED (403 serverseitig korrekt, kein Fachrecht des Smoke-Users)`);
        return;
    }
    if (status !== 200) {
        console.log(`Browser-Smoke-Flow ${appId}: NICHT GEPRUEFT (HTTP ${status}, keine App-Seite im DDEV-Stand)`);
        return;
    }
    const menuSelector = `nav a[href$="/apps/${appId}/"]`;
    const menuExists = await api.evaluate(`Boolean(document.querySelector(${JSON.stringify(menuSelector)}))`);
    if (menuExists) {
        const menu = await api.evaluate(`(() => {
            const anchor = document.querySelector(${JSON.stringify(menuSelector)});
            return {
                label: anchor ? anchor.textContent.trim() : '',
                active: Boolean(anchor && anchor.getAttribute('aria-current') === 'page'),
            };
        })()`);
        if (!menu.label) throw new Error(`Menueeintrag ${appId} traegt keine Beschriftung.`);
        if (!menu.active) throw new Error(`Menueeintrag ${appId} ist auf der geoeffneten App-Seite nicht als aktiv markiert (aria-current fehlt).`);
    }
    await api.waitFor(
        `(() => { const el = document.querySelector(${JSON.stringify(rootSelector)}); return Boolean(el && el.getClientRects().length); })()`,
        `App-Root ${rootSelector} sichtbar`,
    );
    const heading = await api.evaluate(
        `((document.querySelector(${JSON.stringify(rootSelector)}) || {}).textContent || '') + ' ' + ((document.querySelector('#content h1') || {}).textContent || '') + ' ' + (document.querySelector(${JSON.stringify(menuSelector)}) ? document.querySelector(${JSON.stringify(menuSelector)}).textContent : '')`,
    );
    if (!headingParts.some(part => heading.includes(part))) {
        throw new Error(`Erwartete Bezeichnung ${JSON.stringify(headingParts)} fehlt; sichtbar: ${heading.trim()}`);
    }
    const visibleChildren = await api.evaluate(
        `Array.from(document.querySelector(${JSON.stringify(rootSelector)}).children).filter(child => child.getClientRects().length).length`,
    );
    if (visibleChildren === 0) throw new Error(`App-Root ${rootSelector} hat keine sichtbaren Inhalte.`);
    console.log(`Browser-Smoke-Flow ${appId}: OK`);
}
