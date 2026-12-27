const designPreview = document.querySelector('.ip-design-preview iframe');
const designPreviewName = document.querySelector('.ip-design-preview-name');
let editingDesign = null;
let draftTimer;

function showDesignPreview(url) {
    if (designPreview && url && designPreview.getAttribute('src') !== url) {
        designPreview.setAttribute('src', url);
    }
}

function showDraftDesign(form) {
    if (!designPreview) {
        return;
    }
    editingDesign = form;
    const name = form.elements.design_name.value.trim();
    designPreviewName.textContent = ' · ' + (name || 'Nieuwe vormgeving');
    const url = new URL(designPreview.dataset.activePreview);
    url.searchParams.set('promotie_concept', '1');
    url.searchParams.set('concept_kant', form.elements.side.value);
    url.searchParams.set('concept_stijl', form.elements.style.value);
    url.searchParams.set('concept_beeld', form.elements.image.value);
    window.clearTimeout(draftTimer);
    draftTimer = window.setTimeout(() => showDesignPreview(url.href), 120);
}

if (designPreview) {
    let hoverTimer;
    const show = (url) => {
        if (!editingDesign) {
            showDesignPreview(url);
        }
    };
    document.querySelectorAll('.ip-design-table tr[data-preview]').forEach((row) => {
        row.addEventListener('mouseenter', () => {
            hoverTimer = window.setTimeout(() => show(row.dataset.preview), 100);
        });
        row.addEventListener('mouseleave', () => {
            window.clearTimeout(hoverTimer);
            show(designPreview.dataset.activePreview);
        });
        row.addEventListener('focusin', () => show(row.dataset.preview));
        row.addEventListener('focusout', (event) => {
            if (!row.contains(event.relatedTarget) && !row.matches(':hover')) {
                show(designPreview.dataset.activePreview);
            }
        });
    });
}

document.querySelectorAll('.ip-design-editor').forEach((form) => {
    const panel = form.closest('.ip-design-fields');
    panel.addEventListener('toggle', () => {
        if (panel.open) {
            showDraftDesign(form);
        } else if (editingDesign === form) {
            window.clearTimeout(draftTimer);
            editingDesign = null;
            designPreviewName.textContent = '';
            const other = document.querySelector('.ip-design-fields[open] .ip-design-editor');
            if (other) {
                showDraftDesign(other);
            } else {
                showDesignPreview(designPreview.dataset.activePreview);
            }
        }
    });
    form.addEventListener('input', () => showDraftDesign(form));
    form.addEventListener('change', () => showDraftDesign(form));
    if (panel.open) {
        showDraftDesign(form);
    }
    const field = form.elements.image;
    const label = form.querySelector('.ip-design-image-name');
    form.querySelector('.ip-design-image').addEventListener('click', () => {
        const picker = wp.media({
            title: 'Kies een afbeelding voor deze vormgeving',
            library: { type: 'image' },
            button: { text: 'Afbeelding gebruiken' },
            multiple: false
        });
        picker.on('select', () => {
            const image = picker.state().get('selection').first().toJSON();
            field.value = image.id;
            label.textContent = image.title || image.filename;
            showDraftDesign(form);
        });
        picker.open();
    });
    form.querySelector('.ip-design-reset')?.addEventListener('click', () => {
        field.value = '0';
        label.textContent = 'Standaardillustratie';
        showDraftDesign(form);
    });
});
