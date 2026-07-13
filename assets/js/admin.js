document.addEventListener('DOMContentLoaded', function () {

    const independentBlocks = (window.rrze_block_control &&
        window.rrze_block_control.independentBlocks) || [];

    function isIndependent(slug) {
        return independentBlocks.includes(slug);
    }

    /*
     * -----------------------------------------
     * Helper: Convert comma list to clean array
     * -----------------------------------------
     */
    function parseList(value) {
        if (!value) return [];
        return value
            .split(',')
            .map(function (v) {
                return v.trim();
            })
            .filter(Boolean);
    }

    /*
     * -----------------------------------------
     * Get label element by block slug
     * -----------------------------------------
     */
    function getLabel(slug) {
        if (!slug) return null;

        try {
            return document.querySelector(
                '[data-block="' + CSS.escape(slug) + '"]'
            );
        } catch (e) {
            return null;
        }
    }

    /*
     * -----------------------------------------
     * Get checkbox inside label by slug
     * -----------------------------------------
     */
    function getCheckboxes(slug) {
        if (!slug) return [];
        try {
            return Array.from(document.querySelectorAll('[data-block="' + CSS.escape(slug) + '"] input[type="checkbox"]'
        ));
        } catch (e) {
            return [];
        }
    }


    /*
     * -----------------------------------------
     * Activate parents recursively (UPWARD)
     * -----------------------------------------
     */
    function activateParents(slug, visited = new Set()) {
        if (visited.has(slug)) return;
        visited.add(slug);

        if (isIndependent(slug)) return;

        const label = getLabel(slug);
        if (!label) return;

        const parents = parseList(label.dataset.parents);
        parents.forEach(function (parentSlug) {
            const parentCheckboxes = getCheckboxes(parentSlug);
            if (!parentCheckboxes.length) return;
            parentCheckboxes.forEach(function (cb) {
                if (!cb.checked) cb.checked = true;
            });
            activateParents(parentSlug, visited);
        });
    }


    /*
     * -----------------------------------------
     * Toggle children recursively (DOWNWARD)
     * -----------------------------------------
     */
    function toggleChildren(slug, state, visited = new Set()) {
        if (visited.has(slug)) return;
        visited.add(slug);

        const labels = document.querySelectorAll('[data-block="' + CSS.escape(slug) + '"]');
        if (!labels.length) return;

        const children = parseList(labels[0].dataset.children);

        labels.forEach(function (label) {
            const cb = label.querySelector('input[type="checkbox"]');
            if (cb) cb.checked = state;
        });

        children.forEach(function (childSlug) {
            toggleChildren(childSlug, state, visited);
        });
    }


    /*
     * -----------------------------------------
     * Deactivate parents recursively (UPWARD)
     * Only if no child is still checked
     * -----------------------------------------
     */
    function deactivateParents(slug, visited = new Set()) {
        if (visited.has(slug)) return;
        visited.add(slug);

        if (isIndependent(slug)) return;

        const label = getLabel(slug);
        if (!label) return;

        const parents = parseList(label.dataset.parents);
        parents.forEach(function (parentSlug) {
            const parentLabel = getLabel(parentSlug);
            if (!parentLabel) return;

            const allLabels = document.querySelectorAll('[data-block]');
            let anyChecked = false;
            allLabels.forEach(function (lbl) {
                const parentList = parseList(lbl.dataset.parents);
                if (parentList.includes(parentSlug)) {
                    const cb = lbl.querySelector('input[type="checkbox"]');
                    if (cb && cb.checked) anyChecked = true;
                }
            });

            if (!anyChecked) {
                const parentCheckboxes = getCheckboxes(parentSlug);
                if (!parentCheckboxes.length) return;
                parentCheckboxes.forEach(function (cb) {
                    cb.checked = false;
                });
                deactivateParents(parentSlug, visited);
            }
        });
    }


    /*
     * -----------------------------------------
     * Checkbox change handler
     * -----------------------------------------
     */
    document.querySelectorAll('input[name="blocks[]"]').forEach(function (checkbox) {

        checkbox.addEventListener('change', function () {

            const label = checkbox.closest('label');
            if (!label) return;

            const slug = label.dataset.block;
            if (!slug) return;

            if (checkbox.checked) {

                activateParents(slug);
                toggleChildren(slug, true);

            } else {

                toggleChildren(slug, false);
                deactivateParents(slug);
            }
        });
    });

    /*
     * -----------------------------------------
     * "Select all" toggle per category
     * -----------------------------------------
     */
    document.querySelectorAll('.bc-select-all-category').forEach(function (button) {

        button.addEventListener('click', function () {

            const fieldset = button.closest('.bc-block-category');
            if (!fieldset) return;

            const checkboxes = fieldset.querySelectorAll('input[name="blocks[]"]');
            const hideAll = !button.classList.contains('is-active');

            checkboxes.forEach(function (checkbox) {

                const newState = !hideAll; // hideAll=true → checked=false

                if (checkbox.checked === newState) return;

                checkbox.checked = newState;
                checkbox.dispatchEvent(new Event('change', {bubbles: true}));
            });

            /*
             * Active state means: all blocks hidden
             */
            button.classList.toggle('is-active', hideAll);
        });
    });

});
