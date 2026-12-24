// node --experimental-strip-types tests/json.mjs
import assert from 'node:assert/strict';
import { less, more, put, read, wrongLine } from '../src/plugins/json.ts';

const text = '{\r\n  "A": 5.0,\n  "Id": 76561198000000001,\n  "Say": "a \\"b\\" \\u00e4",\n  "On": true, "No": null,\n  "L": [\n    "x",\n    "y"\n  ],\n  "E": [], "G": {"in": -1e3}\n}\n';
const whole = read(text);
const of = (name, from = whole) => from.inside.find((one) => one.name === name).value;
assert.equal(of('Say').said, 'a "b" ä');
assert.equal(of('Id').said, '76561198000000001');
assert.deepEqual(whole.inside.map((one) => one.value.kind), ['number', 'number', 'text', 'switch', 'nothing', 'list', 'list', 'group']);
assert.equal(put(text, of('A'), '7.5'), text.replace('5.0', '7.5'));
assert.equal(put(text, of('in', of('G')), '2'), text.replace('-1e3', '2'));
assert.equal(more(text, of('L')), text.replace('"y"', '"y",\n    "y"'));
assert.equal(more(text, of('E')), text.replace('[]', '[""]'));
assert.equal(less(text, of('L'), 0), text.replace('"x",\n    ', ''));
assert.equal(less(text, of('L'), 1), text.replace(',\n    "y"', ''));
assert.ok(JSON.parse(less(more(text, of('L')), read(more(text, of('L'))).inside[5].value, 1)));
assert.deepEqual(JSON.parse(more('["a"]', read('["a"]'))), ['a', 'a']);
assert.equal(less('["a"]', read('["a"]'), 0), '[]');
for (const bad of ['', '{', '{"a":}', '[1,]', '{"a":1,}', '01', '"a', '{"a" 1}', '1 2', '[' .repeat(500), "{'a':1}", '{"a":1} x', 'nul']) {
    assert.equal(read(bad), null, bad);
    assert.throws(() => JSON.parse(bad));
}
for (const good of ['1', ' [ ] ', '{}', '[[1,2],{"a":[{}]}]', '-0.5E+2', '"\\\\"']) assert.ok(read(good), good);
assert.equal(wrongLine('{"a": 1,\n "b": }'), 2);
assert.equal(wrongLine('{\n"a": "open\n}'), 3);
assert.equal(wrongLine('{}\n\nx'), 3);
assert.equal(wrongLine(text), null);
console.log('JSON right.');
