// Regression coverage for shared backend list operations, using the shipped code.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../admin/dashboard/scripts/media.php'), 'utf8');
const operations = source.slice(source.indexOf('    function getNestedValue('), source.indexOf('    // Collect all content'));
let snapshots = [], pending = null, open = new Set(['cards.items.0.details']), renders = 0;
const context = vm.createContext({
    currentContent: {},
    pushUndoSnapshot() { if (pending) { pending(); pending = null; } snapshots.push(JSON.stringify(context.currentContent)); },
    getOpenGroupPaths() { return open; },
    restoreOpenGroupPaths(paths) { open = paths; },
    renderEditor() { renders++; },
    markDirty() {},
});
vm.runInContext(operations, context);
const entries = [
    {title:'A', href:'/a', image:{src:'/a.webp'}},
    {title:'B', href:'/b', hidden:true},
    {title:'C', href:'/c'},
];
for (const numbered of [false, true]) {
    context.currentContent = {cards:{items:numbered ? Object.fromEntries(entries.map((x,i)=>[i,structuredClone(x)])) : structuredClone(entries)}, unrelated:{keep:'yes'}};
    pending = () => { context.currentContent.cards.items[0].title = 'Unsaved title'; };
    context.reorderEditorList('cards.items', 0, 2);
    let list = context.currentContent.cards.items;
    assert.equal(Array.isArray(list), !numbered);
    assert.equal(list[2].title, 'Unsaved title');
    assert.equal(list[2].href, '/a');
    assert.equal(list[2].image.src, '/a.webp');
    assert.equal(list[0].hidden, true);
    assert.equal(context.currentContent.unrelated.keep, 'yes');
    assert.equal(JSON.parse(snapshots.at(-1)).cards.items[0].title, 'Unsaved title');
    context.moveArrayItem('cards.items', 2, -1);
    assert.equal(context.currentContent.cards.items[1].href, '/a');
    const before = JSON.stringify(context.currentContent), count = renders;
    context.reorderEditorList('cards.items', -1, 2);
    context.reorderEditorList('cards.items', 0, 99);
    assert.equal(JSON.stringify(context.currentContent), before);
    assert.equal(renders, count);
    context.removeArrayItem('cards.items', 1);
    assert.equal(Object.keys(context.currentContent.cards.items).length, 2);
    assert.equal(Array.isArray(context.currentContent.cards.items), !numbered);
}
assert.equal(context.isEditorList({title:'Not a list'}), false);
assert.equal(context.isEditorList({'0':{},'2':{}}), false);
assert.equal(context.isEditorList({}, 'cards.items'), true);
console.log('PASS: arrays and numbered lists preserve pending edits, references, hidden state, undo snapshots and storage shape. Invalid moves are ignored.');
context.currentContent={cards:[{reference:{type:'content-reference',kind:'page',categories:['topics'],target:'page:a',label:'A',titleOverride:'Own title',imageOverride:{src:'/own.webp'}}},{reference:{type:'content-reference',target:'page:b'}}]};
context.addArrayItem('cards');
assert.equal(context.currentContent.cards[2].reference.type,'content-reference');
assert.equal(context.currentContent.cards[2].reference.target,'');
assert.equal(context.currentContent.cards[2].reference.categories[0],'topics');
assert.equal(context.currentContent.cards[2].reference.titleOverride,undefined);
context.reorderEditorList('cards',0,1);
assert.equal(context.currentContent.cards[1].reference.target,'page:a');
assert.equal(context.currentContent.cards[1].reference.imageOverride.src,'/own.webp');
console.log('PASS: new reference cards retain filters; sorting preserves target and overrides.');
