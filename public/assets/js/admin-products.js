(() => {
    'use strict';
    const form = document.getElementById('productForm');
    const modal = document.getElementById('productModal');
    if (!form || !modal) return;
    const customGroup = form.querySelector('[data-custom-name-group]');
    const field = (name) => form.elements.namedItem(name);
    const nameSelect = field('name');
    const customName = field('custom_name');
    const nutritionFields = ['serving_size','calories','protein_g','carbohydrates_g','fat_g','sugar_g','fiber_g','sodium_mg'];
    const setCustomName = (show, value = '') => {
        if (customGroup) customGroup.hidden = !show;
        if (!customName) return;
        customName.disabled = !show;
        customName.required = show;
        customName.value = value;
    };
    nameSelect?.addEventListener('change', () => {
        const option = nameSelect.selectedOptions[0];
        setCustomName(option?.value === '__other__');
        if (!option?.dataset.categorySlug) return;
        const categorySelect = field('category_id');
        const category = Array.from(categorySelect.options).find(item => item.dataset.slug === option.dataset.categorySlug);
        categorySelect.value = category ? category.value : '';
        field('price').value = option.dataset.price;
        field('stock_unit').value = option.dataset.stockUnit;
        field('is_available').checked = option.dataset.price !== '';
    });
    const setValue = (name, value) => {
        const control = field(name);
        if (control) control.value = value ?? '';
    };
    const resetForm = () => {
        form.reset();
        form.action = form.dataset.baseAction;
        field('is_available').checked = true;
        setValue('reorder_level', 5);
        setValue('max_stock', 50);
        form.querySelectorAll('input[name="allergen_ids[]"]').forEach(checkbox => { checkbox.checked = false; });
        const legacy = form.querySelector('[data-legacy-allergens]');
        if (legacy) legacy.textContent = '';
        setValue('name', '');
        setCustomName(false);
    };
    // Bootstrap passes the clicked trigger as relatedTarget. Populate before showing,
    // and never leave an invalid edit pointing at the create endpoint.
    modal.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        if (!button?.hasAttribute('data-edit-product')) {
            resetForm();
            return;
        }
        try {
            const product = JSON.parse(button.dataset.editProduct || '{}');
            const id = String(product.id ?? '');
            if (!/^[1-9][0-9]*$/.test(id) || !nameSelect || !customName) {
                throw new Error('Invalid product data or missing product fields.');
            }
            resetForm();
            form.action = `${form.dataset.baseAction}/${id}`;
            ['category_id','description','price','standard_unit_cost','stock_unit','sku','barcode','reorder_level','max_stock',...nutritionFields].forEach(name => setValue(name, product[name]));
            setValue('image', '');
            setValue('image_url', /^https:\/\//i.test(String(product.image || '')) ? product.image : '');
            ['is_available','is_featured','is_healthy_choice'].forEach(name => {
                const control = field(name);
                if (control) control.checked = Number(product[name]) === 1;
            });
            const legacy = form.querySelector('[data-legacy-allergens]');
            if (legacy) legacy.textContent = product.allergens ? `Original text: ${product.allergens}` : '';
            const assigned = new Set(Array.isArray(product.allergen_ids) ? product.allergen_ids.map(Number) : []);
            form.querySelectorAll('input[name="allergen_ids[]"]').forEach(checkbox => {
                checkbox.checked = assigned.has(Number(checkbox.value));
            });
            const inCatalog = Array.from(nameSelect.options).some(option => option.dataset.categorySlug && option.value === product.name);
            nameSelect.value = inCatalog ? product.name : '__other__';
            setCustomName(!inCatalog, inCatalog ? '' : (product.name || ''));
        } catch (error) {
            event.preventDefault();
            console.error('Unable to load product for editing.', error);
            window.alert('Unable to load this product. Refresh the page and try again.');
        }
    });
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
