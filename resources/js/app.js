import { mountSchemaEditor } from './schema-editor';
document.addEventListener('DOMContentLoaded', () => {
    const themeButtons = [...document.querySelectorAll('[data-theme-toggle]')];
    const systemTheme = matchMedia('(prefers-color-scheme: dark)');
    const isDark = () => document.documentElement.dataset.theme
        ? document.documentElement.dataset.theme === 'dark'
        : systemTheme.matches;
    const updateThemeButtons = () => {
        themeButtons.forEach(button => button.setAttribute('aria-pressed', String(isDark())));
    };
    themeButtons.forEach(button => {
        button.hidden = false;
        button.addEventListener('click', () => {
            const theme = isDark() ? 'light' : 'dark';
            document.documentElement.dataset.theme = theme;
            try { localStorage.setItem('bunyan-theme', theme); } catch {}
            updateThemeButtons();
        });
    });
    updateThemeButtons();
    systemTheme.addEventListener('change', updateThemeButtons);

    const menuTriggers = new Map();
    const setMenu = (id, open) => {
        const menu = document.getElementById(id);
        if (!menu) return;
        menu.dataset.open = String(open);
        document.querySelectorAll(`[data-menu-toggle="${id}"]`).forEach(button => button.setAttribute('aria-expanded', String(open)));
        const backdrop = document.querySelector(`[data-menu-dismiss="${id}"]`);
        if (backdrop) backdrop.dataset.open = String(open);
        if (id === 'admin-navigation' && matchMedia('(max-width:1000px)').matches) {
            document.body.style.overflow = open ? 'hidden' : '';
            document.querySelector('.main-wrapper').inert = open;
            if (open) menu.querySelector('button,a')?.focus();
            else menuTriggers.get(id)?.focus();
        }
    };
    document.querySelectorAll('[data-menu-toggle]').forEach(button => button.addEventListener('click', () => {
        const id = button.dataset.menuToggle;
        if (!document.getElementById(id)?.contains(button)) menuTriggers.set(id, button);
        setMenu(id, document.getElementById(id)?.dataset.open !== 'true');
    }));
    document.querySelectorAll('[data-menu-dismiss]').forEach(button => button.addEventListener('click', () => setMenu(button.dataset.menuDismiss, false)));
    document.addEventListener('keydown', event => {
        const drawer = document.querySelector('#admin-navigation[data-open="true"]');
        if (event.key === 'Escape') {
            document.querySelectorAll('[data-open="true"][id]').forEach(menu => {
                const focusWasInside = menu.contains(document.activeElement);
                setMenu(menu.id, false);
                if (focusWasInside) menuTriggers.get(menu.id)?.focus();
            });
        }
        if (event.key === 'Tab' && drawer && matchMedia('(max-width:1000px)').matches) {
            const controls = [...drawer.querySelectorAll('a,button,input,select')].filter(el => !el.disabled && el.getClientRects().length);
            const first = controls[0], last = controls.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    matchMedia('(max-width:1000px)').addEventListener('change', () => {
        setMenu('admin-navigation', false);
        document.body.style.overflow = '';
        const wrapper = document.querySelector('.main-wrapper');
        if (wrapper) wrapper.inert = false;
    });
    document.querySelectorAll('.public-nav a').forEach(link => link.addEventListener('click', () => setMenu('public-navigation', false)));
    document.querySelector('[data-sidebar-collapse]')?.addEventListener('click', event => {
        const collapsed = document.body.classList.toggle('sidebar-collapsed');
        event.currentTarget.setAttribute('aria-expanded',String(!collapsed));
        event.currentTarget.setAttribute('aria-label',collapsed ? 'توسيع قائمة الإدارة' : 'طي قائمة الإدارة');
    });
    document.querySelectorAll('.sidebar-nav a').forEach(link => { link.title = link.textContent.trim(); });
    document.querySelectorAll('.sidebar-nav li.active a').forEach(link => link.setAttribute('aria-current', 'page'));
    document.querySelectorAll('a.btn-secondary').forEach(link => {
        if (link.href === location.href && new URL(link.href).pathname === location.pathname) link.setAttribute('aria-current', 'page');
    });
    document.querySelectorAll('input[type=email]').forEach(input => { input.autocomplete ||= 'email'; input.dir = 'ltr'; });
    document.querySelectorAll('input[type=password]').forEach(input => { input.autocomplete ||= 'current-password'; });
    document.querySelectorAll('.alert-error').forEach(alert => { alert.setAttribute('role', 'alert'); });
    document.querySelectorAll('.alert-success').forEach(alert => { alert.setAttribute('role', 'status'); });

    // Give existing server-rendered operational forms explicit accessible labels.
    document.querySelectorAll('input:not([type=hidden]),select,textarea').forEach((field, index) => {
        if (field.labels?.length || field.hasAttribute('aria-label')) return;
        const siblingLabel = field.previousElementSibling?.matches('label') ? field.previousElementSibling : null;
        if (siblingLabel && !siblingLabel.htmlFor) {
            field.id ||= `field-${index}`;
            siblingLabel.htmlFor = field.id;
            return;
        }
        const cell = field.closest('td');
        const header = cell?.closest('table')?.querySelectorAll('thead th')[cell.cellIndex]?.textContent.trim();
        const names = {source_run_id:'الدفعة المصدر لنسخ النموذج',status:'الحالة', moderation_status:'حالة المراجعة', assigned_to:'المسؤول عن المتابعة', internal_notes:'ملاحظات المتابعة الداخلية', enrollment_a_id:'الطالب الأول', enrollment_b_id:'الطالب الثاني', deadline_at:'موعد تسليم المهمة', questions:'أسئلة نموذج التسجيل بصيغة JSON'};
        const label = names[field.name] || field.placeholder || header;
        if (label) field.setAttribute('aria-label', label);
    });
    const errorMessages = JSON.parse(document.getElementById('form-errors')?.textContent || '{}');
    let firstInvalidField;
    document.querySelectorAll('input,select,textarea').forEach((field,index) => {
        const key = field.name.replace(/\[([^\]]*)\]/g, '.$1').replace(/\.$/, '');
        const errors = errorMessages[key];
        if (!errors?.length) return;
        const message = document.createElement('p');
        message.className = 'field-error'; message.id = 'field-error-'+index; message.textContent = errors.join(' ');
        field.after(message); field.setAttribute('aria-invalid','true');
        field.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'),message.id].filter(Boolean).join(' '));
        firstInvalidField ||= field;
    });
    const errorSummary = document.querySelector('[data-error-summary]');
    errorSummary?.querySelectorAll('[data-error-field]').forEach(item => {
        const field = [...document.querySelectorAll('input,select,textarea')].find(input =>
            input.name.replace(/\[([^\]]*)\]/g, '.$1').replace(/\.$/, '') === item.dataset.errorField
            && input.type !== 'hidden');
        if (!field) return;

        if (!field.id) field.id = `error-target-${[...item.parentNode.children].indexOf(item)}`;
        const link = document.createElement('a');
        link.href = `#${field.id}`;
        link.textContent = item.textContent;
        link.addEventListener('click', () => {
            const disclosure = field.closest('details');
            if (disclosure) disclosure.open = true;
            field.focus();
        });
        item.replaceChildren(link);
    });
    (errorSummary ?? firstInvalidField)?.focus();
    document.querySelectorAll('[data-schema-editor]').forEach(mountSchemaEditor);
    document.querySelectorAll('form').forEach(form => form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        if (form.dataset.submitting === 'true') { event.preventDefault(); return; }
        form.dataset.submitting = 'true';
        form.setAttribute('aria-busy', 'true');
        if (event.submitter) {
            event.submitter.dataset.originalLabel = event.submitter.innerHTML;
            event.submitter.textContent = form.method.toLowerCase() === 'get' ? 'جارٍ البحث…' : 'جارٍ الحفظ…';
        }
    }));
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('form[data-submitting]').forEach(form => {
            delete form.dataset.submitting;
            form.removeAttribute('aria-busy');
            form.querySelectorAll('[data-original-label]').forEach(button => { button.innerHTML = button.dataset.originalLabel; delete button.dataset.originalLabel; });
        });
    });
    const catalogTools = document.querySelector('[data-catalog-tools]');
    if (catalogTools) {
        const search = document.getElementById('program-search');
        const type = document.getElementById('program-type');
        const availability = document.getElementById('program-availability');
        const cards = [...document.querySelectorAll('#programs .program-card')];
        const count = document.getElementById('catalog-count');
        const empty = document.getElementById('catalog-empty');

        const filterCatalog = () => {
            const query = search.value.trim().toLocaleLowerCase('ar');
            let visible = 0;
            cards.forEach(card => {
                const matchesProgram = card.textContent.toLocaleLowerCase('ar').includes(query)
                    && (type.value === 'all' || card.dataset.type === type.value);
                const runs = [...card.querySelectorAll('[data-registration]')];
                runs.forEach(run => {
                    run.hidden = availability.value !== 'all' && run.dataset.registration !== availability.value;
                });
                card.hidden = !matchesProgram || !runs.some(run => !run.hidden);
                if (!card.hidden) visible++;
            });
            count.textContent = `البرامج المطابقة: ${visible}`;
            empty.hidden = visible !== 0 || !cards.length;
        };

        if (cards.length) catalogTools.hidden = false;
        search.addEventListener('input', filterCatalog);
        type.addEventListener('change', filterCatalog);
        availability.addEventListener('change', filterCatalog);
        document.getElementById('catalog-reset').addEventListener('click', () => {
            search.value = '';
            type.value = 'all';
            availability.value = 'all';
            filterCatalog();
            search.focus();
        });
        if (cards.length) filterCatalog();
    }
    document.querySelectorAll('.table-responsive').forEach((container, index) => {
        container.tabIndex = 0;
        container.setAttribute('role', 'region');
        container.setAttribute('aria-label', 'جدول البيانات — يمكن تمريره أفقيًا');
        const table = container.querySelector('table');
        if (!table) return;
        const rows = [...table.querySelectorAll('tbody > tr')].filter(row => !row.querySelector('td[colspan]') || row.cells.length > 1);
        if (rows.length < 2) return;
        const toolbar = document.createElement('div');
        toolbar.className = 'table-tools';
        const label = document.createElement('label');
        label.htmlFor = `table-search-${index}`;
        label.textContent = 'بحث في السجلات المعروضة';
        const input = document.createElement('input');
        input.type = 'search'; input.id = label.htmlFor; input.placeholder = 'اكتب اسمًا أو رمزًا…';
        const count = document.createElement('span');
        count.className = 'table-count'; count.setAttribute('role', 'status');
        count.textContent = `${rows.length} سجل معروض`;
        toolbar.append(label,input,count); container.before(toolbar);
        input.addEventListener('input', () => {
            const query = input.value.trim().toLocaleLowerCase('ar');
            let visible = 0;
            rows.forEach(row => { row.hidden = !row.textContent.toLocaleLowerCase('ar').includes(query); if (!row.hidden) visible++; });
            count.textContent = visible ? `${visible} سجل مطابق في الصفحة الحالية` : 'لا توجد نتائج في الصفحة الحالية. امسح البحث أو انتقل إلى صفحة أخرى.';
        });
    });
});

// Submit community inquiries without losing the reader's place.
document.addEventListener('DOMContentLoaded', () => {
 const form=document.querySelector('form[action$="/inquiries"]');
 if(!form) return;
 const feedback=document.createElement('div'); feedback.tabIndex=-1; feedback.setAttribute('role','status'); form.prepend(feedback);
 form.addEventListener('submit',async event=>{
  event.preventDefault();
  const button=event.submitter, label=button?.dataset.originalLabel || button?.innerHTML;
  if(button) button.disabled=true;
  feedback.textContent='';
  form.querySelectorAll('[aria-invalid]').forEach(el=>el.removeAttribute('aria-invalid'));
  try {
   const response=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json'}});
   const data=await response.json();
   if(!response.ok) {
    feedback.className='alert alert-error';
    feedback.textContent=response.status===422 ? Object.values(data.errors || {}).flat().join(' ') : 'تعذر إرسال الطلب. حاول مجددًا بعد قليل.';
    Object.keys(data.errors || {}).forEach(name=>form.elements.namedItem(name)?.setAttribute('aria-invalid','true'));
   } else { feedback.className='alert alert-success'; feedback.textContent=data.message; form.reset(); }
  } catch { feedback.className='alert alert-error'; feedback.textContent='تعذر الاتصال. احتفظنا ببياناتك؛ تحقق من الاتصال وأعد المحاولة.'; }
  finally { delete form.dataset.submitting; form.removeAttribute('aria-busy'); if(button){button.disabled=false;button.innerHTML=label;delete button.dataset.originalLabel;} feedback.focus(); }
 });
});
