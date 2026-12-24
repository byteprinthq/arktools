// How the page finds its words when the panel's own loading has nothing. node tests/words.test.mjs
import assert from 'node:assert/strict';
import { fill, load } from '../src/texts.ts';

const de = { tabs: { overview: 'Übersicht' }, mods: { count_one: 'Ein Mod', count_other: ':x Mods: {{count}}' } };
const en = { tabs: { overview: 'Overview', map: 'Map' } };
let n = 0;
const is = (want, got) => (assert.equal(got, want), n++);

is('Übersicht', fill([de, en], 'tabs.overview', {}, 'de'));
is('Map', fill([de, en], 'tabs.map', {}, 'de')); // missing in German: English, not the key
is('Ein Mod', fill([de, en], 'mods.count', { count: 1 }, 'de'));
is(':x Mods: 3', fill([de, en], 'mods.count', { count: 3 }, 'de'));
is('tabs.nope', fill([de, en], 'tabs.nope', {}, 'de'));
is('', fill(undefined, 'tabs.map'));

// A load that failed is an error, so it is asked for again; it is never kept as "no words".
const answer = (words) => async (language) => ({ [language]: { 'ext-arktools::ui': words[language] } });
await assert.rejects(load(async () => Promise.reject(new Error('net')), 'de'));
await assert.rejects(load(answer({ de, en: {} }), 'de'));
is('Übersicht', fill(await load(answer({ de, en }), 'de'), 'tabs.overview', {}, 'de'));
is('Map', fill(await load(answer({ en }), 'ja'), 'tabs.map', {}, 'ja'));
console.log(`All ${n + 2} right.`);
