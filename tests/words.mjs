// The words as the panel's route answers them, nested like the PHP file: node --experimental-strip-types tests/words.mjs
import assert from 'node:assert/strict';
import { fill, flat } from '../src/texts.ts';

const words = flat({ title: 'Werkzeuge', tabs: { overview: 'Übersicht' }, wipe: { left_one: '{{count}} Tag', left_other: '{{count}} Tage' } });
assert.equal(words.title, 'Werkzeuge');
assert.equal(fill(words, 'tabs.overview'), 'Übersicht');
assert.equal(fill(words, 'wipe.left', { count: 1 }, 'de'), '1 Tag');
assert.equal(fill(words, 'wipe.left', { count: 3 }, 'de'), '3 Tage');
assert.deepEqual(flat(undefined), {});
assert.equal(fill(undefined, 'title'), '');
console.log('words: all right');
