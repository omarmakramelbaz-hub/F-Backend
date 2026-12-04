'use strict';

// The WhatsApp/Meta order review: a store in the branch list is prepared by Shubra. Every request and the order
// itself use Shubra (its menu, customers and stock) with the store as the delivery origin; other branches are unchanged.
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const source = fs.readFileSync(path.join(__dirname, '..', 'public/js/dashboard-whatsapp-orders.js'), 'utf8');

function extract(name) {
    const start = source.indexOf('function ' + name + '(');
    assert.ok(start > 0, name + ' exists');
    let depth = 0;
    for (let index = source.indexOf('{', start); index < source.length; index++) {
        if (source[index] === '{') depth++;
        if (source[index] === '}' && --depth === 0) return source.slice(start, index + 1);
    }
    throw new Error('Unterminated ' + name);
}

const context = {storeFulfillment: {'f:309': 'f:301'}};
vm.createContext(context);
vm.runInContext(['workBranch', 'originOf', 'withOrigin'].map(extract).join('\n'), context);

assert.strictEqual(context.workBranch('f:309'), 'f:301');
assert.strictEqual(context.workBranch('f:94'), 'f:94');
assert.strictEqual(context.originOf('f:309'), 'f:309');
assert.strictEqual(context.originOf('f:94'), '');
assert.deepStrictEqual(JSON.parse(JSON.stringify(context.withOrigin({branch: context.workBranch('f:309')}, 'f:309'))),
    {branch: 'f:301', delivery_origin_branch: 'f:309'});
assert.deepStrictEqual(JSON.parse(JSON.stringify(context.withOrigin({branch: context.workBranch('f:94')}, 'f:94'))), {branch: 'f:94'});

// Every request that names a branch sends Shubra for a store; delivery requests and the order carry the store.
for (const expected of [
    "endpoint('delivery_settings', withOrigin({branch: workBranch(branch)}, branch))",
    "endpoint('customers', {branch: workBranch(branch), phone: phone})",
    "endpoint('address_suggestions', {branch: workBranch(branch), query: query})",
    "withOrigin({branch: workBranch(branch), latitude:",
    "url.searchParams.set('branch', workBranch(branch))",
    "withOrigin({expected_revision: Number(draft.revision), branch: workBranch(fields.branch.value),",
]) assert.ok(source.includes(expected), expected);
assert.ok(!/\{branch: branch[,}]/.test(source), 'no request sends the chosen store itself as the branch');
// The branch list learns which entries Shubra fulfils; a reviewed Shubra order of a store shows that store.
assert.ok(source.includes('storeFulfillment[branch.value] = branch.fulfillment_branch'));
assert.ok(source.includes('storeFulfillment[reviewed.delivery_origin_branch] === reviewed.branch'));
console.log('whatsapp orders store branch: ok');
