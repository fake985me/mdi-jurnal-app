export function isPageLoadError(error) {
    return /Failed to fetch dynamically imported module|Importing a module script failed|error loading dynamically imported module|Loading chunk .+ failed/i.test(error?.message || '');
}

// Refresh an outdated entry bundle once, preserving the requested route.
// A time guard prevents reload loops when the failure is a network outage.
export function recoverPageLoad(error, target, browser = window) {
    if (!isPageLoadError(error)) return false;
    const url = new URL(target || browser.location.href, browser.location.href);
    if (url.origin !== browser.location.origin) return false;
    try {
        const key = 'mdi-module-reload';
        const previous = JSON.parse(browser.sessionStorage.getItem(key) || 'null');
        if (previous?.url === url.href && Date.now() - previous.time < 60000) return false;
        browser.sessionStorage.setItem(key, JSON.stringify({ url: url.href, time: Date.now() }));
    } catch {
        // Without a persistent guard, leave recovery to a manual refresh.
        return false;
    }
    browser.location.replace(url.href);
    return true;
}
