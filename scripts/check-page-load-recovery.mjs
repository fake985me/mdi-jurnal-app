import assert from 'node:assert/strict';
import { recoverPageLoad } from '../resources/js/utils/pageLoadError.js';

const stored = new Map(), redirects = [];
const browser = {
  location: { origin: 'http://127.0.0.1:8000', href: 'http://127.0.0.1:8000/dashboard', replace: url => redirects.push(url) },
  sessionStorage: { getItem: key => stored.get(key), setItem: (key, value) => stored.set(key, value) },
};
const failure = new Error('Failed to fetch dynamically imported module: /build/assets/old-project.js');
const target = '/dashboard/projects/1/installation?tab=requests#history';
assert.equal(recoverPageLoad(new Error('Unauthorized'), target, browser), false);
assert.equal(recoverPageLoad(failure, target, browser), true);
assert.equal(redirects[0], browser.location.origin + target);
assert.equal(recoverPageLoad(failure, target, browser), false, 'Persistent failure must not cause a reload loop');
assert.equal(recoverPageLoad(failure, 'https://example.com/', browser), false);
stored.clear();
browser.sessionStorage.setItem = () => { throw new Error('Storage blocked'); };
assert.equal(recoverPageLoad(failure, target, browser), false);
console.log('PASS stale module recovery, target preservation, auth errors, reload guard and storage failure');
