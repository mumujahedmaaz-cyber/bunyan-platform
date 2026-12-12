export function parseQuestions(value) {
    const questions = JSON.parse(value);
    if (!Array.isArray(questions) || questions.some(question => !question || typeof question !== 'object' || Array.isArray(question))) {
        throw new Error('يجب أن تكون الأسئلة قائمة من تعريفات الحقول.');
    }
    return questions;
}

export function updateQuestion(questions, index, key, value) {
    return questions.map((question, position) => position === index ? { ...question, [key]: value } : question);
}

export function mountSchemaEditor(source) {
    let questions;
    try { questions = parseQuestions(source.value); } catch { return; }
    const types = {short_text:'إجابة قصيرة',long_text:'إجابة مطوّلة',url:'رابط',number:'رقم',single_select:'اختيار واحد',multi_select:'اختيارات متعددة',rating_1_5:'تقييم من 1 إلى 5'};
    const editor = document.createElement('div'); editor.className = 'schema-editor';
    const list = document.createElement('div');
    const toolbar = document.createElement('div'); toolbar.className = 'table-tools';
    const add = document.createElement('button'); add.type = 'button'; add.className = 'btn-secondary'; add.textContent = '+ إضافة سؤال';
    const raw = document.createElement('button'); raw.type = 'button'; raw.className = 'btn-secondary'; raw.textContent = 'تحرير JSON المتقدم'; raw.setAttribute('aria-expanded','false');
    const status = document.createElement('p'); status.className = 'schema-status'; status.setAttribute('role','status');
    toolbar.append(add,raw); editor.append(list,toolbar,status); source.before(editor); source.hidden = true; source.required = false;
    const sync = () => { source.value = JSON.stringify(questions,null,2); };
    const render = () => {
        list.replaceChildren();
        questions.forEach((question,index) => {
            const section = document.createElement('fieldset'); section.className = 'schema-question';
            const legend = document.createElement('legend'); legend.textContent = `السؤال ${index+1}`; section.append(legend);
            const field = (key,title,kind='text') => {
                const label = document.createElement('label'); label.textContent = title;
                const input = document.createElement(kind === 'select' ? 'select' : kind === 'textarea' ? 'textarea' : 'input');
                if (kind === 'select') {
                    const choices = {...types}; if (!choices[question.type]) choices[question.type] = question.type;
                    Object.entries(choices).forEach(([value,text]) => { const option = document.createElement('option'); option.value=value; option.textContent=text; input.append(option); });
                } else if (kind !== 'textarea') input.type=kind;
                input.className='form-control';
                input.value = key === 'options' ? (question.options || []).join('\n') : (question[key] ?? (key === 'label_ar' ? question.label ?? '' : ''));
                if (key === 'question_uid') { input.dir='ltr'; input.pattern='[a-z0-9_]{3,64}'; input.title='حروف إنجليزية صغيرة وأرقام وشرطة سفلية، من 3 إلى 64 حرفًا'; }
                if (key === 'label_ar') input.maxLength=300;
                if (['question_uid','label_ar','type'].includes(key)) input.required=true;
                input.addEventListener('input', () => {
                    questions=updateQuestion(questions,index,key,key==='options' ? input.value.split('\n').filter(value=>value.trim()) : input.value); sync();
                });
                label.append(input); section.append(label); return input;
            };
            field('label_ar','نص السؤال');
            const type=field('type','نوع الإجابة','select');
            field('question_uid','معرّف ثابت للسؤال');
            field('help_text','إرشاد للمتقدم (اختياري)');
            const options=field('options','الخيارات — كل خيار في سطر','textarea');
            const showOptions=()=>{ options.parentElement.hidden=!['single_select','multi_select'].includes(type.value); options.required=!options.parentElement.hidden; };
            type.addEventListener('change',showOptions); showOptions();
            const requiredLabel=document.createElement('label'); requiredLabel.className='schema-required';
            const required=document.createElement('input'); required.type='checkbox'; required.checked=Boolean(question.required);
            required.addEventListener('change',()=>{questions=updateQuestion(questions,index,'required',required.checked);sync();});
            requiredLabel.append(required,document.createTextNode('إجابة إلزامية')); section.append(requiredLabel);
            const remove=document.createElement('button'); remove.type='button'; remove.className='btn-danger'; remove.textContent='إزالة السؤال من الإصدار الجديد';
            remove.addEventListener('click',()=>{questions.splice(index,1);sync();render();status.textContent='أُزيل السؤال من المسودة فقط. لن تتغير الإصدارات المنشورة.';add.focus();});
            section.append(remove); list.append(section);
        });
    };
    add.addEventListener('click',()=>{
        let sequence=questions.length+1; while(questions.some(q=>q.question_uid===`question_${sequence}`)) sequence++;
        questions.push({question_uid:`question_${sequence}`,label_ar:'',type:'short_text',required:false});sync();render();list.lastElementChild?.querySelector('input')?.focus();
    });
    raw.addEventListener('click',()=>{
        if(source.hidden){source.hidden=false;list.hidden=true;list.querySelectorAll('input,select,textarea').forEach(el=>el.disabled=true);add.hidden=true;raw.textContent='العودة إلى محرر الأسئلة';raw.setAttribute('aria-expanded','true');source.focus();}
        else {try{questions=parseQuestions(source.value);render();source.hidden=true;list.hidden=false;add.hidden=false;raw.textContent='تحرير JSON المتقدم';raw.setAttribute('aria-expanded','false');status.textContent='تم تحميل الأسئلة في المحرر.';}catch{status.textContent='تعذر قراءة JSON. صحح الصيغة قبل العودة إلى المحرر.';}}
    });
    source.form.addEventListener('submit',event=>{
        if(!source.hidden) return;
        const identifiers=questions.map(q=>q.question_uid);
        if(!questions.length || new Set(identifiers).size!==identifiers.length){event.preventDefault();status.textContent=questions.length?'معرّفات الأسئلة يجب أن تكون فريدة.':'أضف سؤالًا واحدًا على الأقل قبل النشر.';status.tabIndex=-1;status.focus();}
        else sync();
    });
    render();
}
