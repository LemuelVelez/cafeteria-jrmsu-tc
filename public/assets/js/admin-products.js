(() => {
    'use strict';
    const form = document.getElementById('productForm');
    const modal = document.getElementById('productModal');
    if (!form || !modal) return;
    const customGroup = form.querySelector('[data-custom-name-group]');
    const nutritionFields = ['serving_size','calories','protein_g','carbohydrates_g','fat_g','sugar_g','fiber_g','sodium_mg'];
    const setCustomName = (show, value = '') => {
        customGroup.hidden = !show;
        form.elements.custom_name.disabled = !show;
        form.elements.custom_name.required = show;
        form.elements.custom_name.value = value;
    };
    form.elements.name.addEventListener('change', () => {
        const option = form.elements.name.selectedOptions[0];
        setCustomName(option.value === '__other__');
        if (!option.dataset.categorySlug) return;
        const category = Array.from(form.elements.category_id.options).find(item => item.dataset.slug === option.dataset.categorySlug);
        form.elements.category_id.value = category ? category.value : '';
        form.elements.price.value = option.dataset.price;
        form.elements.stock_unit.value = option.dataset.stockUnit;
        form.elements.is_available.checked = option.dataset.price !== '';
    });
    const resetForm = () => {
        form.reset(); form.action = form.dataset.baseAction;
        form.elements.is_available.checked = true; form.elements.reorder_level.value = 5; form.elements.max_stock.value = 50;
        form.querySelectorAll('input[name="allergen_ids[]"]').forEach((checkbox) => { checkbox.checked = false; });
        const legacy = form.querySelector('[data-legacy-allergens]');
        if (legacy) legacy.textContent = '';
        form.elements.name.value = '';
        setCustomName(false);
    };
    document.querySelector('[data-create-product]')?.addEventListener('click', resetForm);
    document.querySelectorAll('[data-edit-product]').forEach((button) => button.addEventListener('click', () => {
        const product = JSON.parse(button.dataset.editProduct || '{}');
        form.action = `${form.dataset.baseAction}/${product.id}`;
        ['category_id','description','price','standard_unit_cost','stock_unit','sku','barcode','reorder_level','max_stock',...nutritionFields].forEach((name) => { if (form.elements[name]) form.elements[name].value = product[name] ?? ''; });
        form.elements.image.value = '';
        form.elements.image_url.value = /^https:\/\//i.test(String(product.image || '')) ? product.image : ''; 
        ['is_available','is_featured','is_healthy_choice'].forEach((name) => { form.elements[name].checked = Number(product[name]) === 1; });
        const legacy = form.querySelector('[data-legacy-allergens]');
        if (legacy) legacy.textContent = product.allergens ? `Original text: ${product.allergens}` : '';
        const assigned = product.allergen_ids || [];
        form.querySelectorAll('input[name="allergen_ids[]"]').forEach((checkbox) => {
            checkbox.checked = assigned.includes(Number(checkbox.value));
        });
        const inCatalog = Array.from(form.elements.name.options).some(option => option.dataset.categorySlug && option.value === product.name);
        form.elements.name.value = inCatalog ? product.name : '__other__';
        setCustomName(!inCatalog, inCatalog ? '' : (product.name || ''));
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }));
    form.querySelector('[data-generate-barcode]')?.addEventListener('click', () => {
        const sku = String(form.elements.sku.value || '').trim();
        if (!sku) { form.elements.sku.focus(); alert('Enter an SKU first.'); return; }
        form.elements.barcode.value = `INT-${sku}`.replace(/[^A-Za-z0-9_-]/g, '').slice(0, 64);
    });
    document.querySelector('[data-select-all-products]')?.addEventListener('change', (event) => {
        document.querySelectorAll('input[name="ids[]"]').forEach((box) => { box.checked = event.target.checked; });
    });
    const nutritionModal = document.getElementById('nutritionVerifyModal');
    const nutritionForm = document.getElementById('nutritionVerifyForm');
    const nutritionUnverifyForm = document.getElementById('nutritionUnverifyForm');
    document.querySelectorAll('[data-verify-nutrition]').forEach(button => button.addEventListener('click', () => {
        if (!nutritionModal || !nutritionForm || !nutritionUnverifyForm) return;
        let product;
        try { product = JSON.parse(button.dataset.verifyNutrition || '{}'); } catch (_) { return; }
        const id = encodeURIComponent(String(product.id));
        nutritionForm.action = nutritionForm.dataset.actionTemplate.replace('{id}', id);
        nutritionUnverifyForm.action = nutritionUnverifyForm.dataset.actionTemplate.replace('{id}', id);
        nutritionForm.reset();
        nutritionForm.elements.nutrition_source.value = product.source || '';
        nutritionForm.elements.nutrition_reference.value = product.reference || '';
        nutritionUnverifyForm.hidden = !product.verified;
        const name = nutritionModal.querySelector('[data-nutrition-product-name]');
        if (name) name.textContent = product.name || '';
        bootstrap.Modal.getOrCreateInstance(nutritionModal).show();
    }));
    const qrModal = document.getElementById('productQrModal');
    document.querySelectorAll('[data-show-product-qr]').forEach((button) => button.addEventListener('click', () => {
        const url = button.dataset.productUrl; const output = qrModal?.querySelector('[data-product-qr-output]');
        if (!output || !window.qrcode) return;
        const qr = window.qrcode(0, 'M'); qr.addData(url); qr.make(); output.innerHTML = qr.createSvgTag({ cellSize: 6, margin: 2 });
        const link = qrModal.querySelector('[data-product-qr-link]'); link.href = url;
        bootstrap.Modal.getOrCreateInstance(qrModal).show();
    }));
})();
