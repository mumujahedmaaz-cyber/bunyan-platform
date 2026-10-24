import test from 'node:test';
import assert from 'node:assert/strict';
import { parseQuestions, updateQuestion } from '../../resources/js/schema-editor.js';

test('schema editor preserves historical identifiers, options and unknown metadata', () => {
    const questions = parseQuestions('[{"question_uid":"experience","label_ar":"الخبرة","type":"single_select","options":["مبتدئ","متقدم"],"required":true,"help_text":"اختر مستوى","extra":{"version":2}}]');
    const changed = updateQuestion(questions, 0, 'label_ar', 'خبرتك البرمجية');
    assert.equal(changed[0].question_uid, 'experience');
    assert.deepEqual(changed[0].options, ['مبتدئ', 'متقدم']);
    assert.deepEqual(changed[0].extra, {version:2});
    assert.equal(changed[0].required, true);
    assert.equal(questions[0].label_ar, 'الخبرة');
});

test('invalid raw JSON and non-question arrays are rejected without normalization', () => {
    for (const raw of ['{', '{}', 'null', '[null]', '[4]', '[[]]']) assert.throws(() => parseQuestions(raw));
});

test('editing one question does not change another question or its options', () => {
    const original = [{question_uid:'first',required:true},{question_uid:'second',options:['أ','ب']}];
    const changed = updateQuestion(original,0,'required',false);
    assert.equal(changed[0].required,false);
    assert.deepEqual(changed[1],original[1]);
    assert.equal(original[0].required,true);
});

test('Arabic labels and technical values survive a serialization round trip', () => {
    const questions = [{question_uid:'github_url',label_ar:'رابط مشروعك على GitHub',type:'url',required:false}];
    assert.deepEqual(parseQuestions(JSON.stringify(questions)), questions);
});
