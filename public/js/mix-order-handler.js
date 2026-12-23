/**
 * Handle MIX order specific functionality
 */
window.MixOrderHandler = {
    apiRawMaterialsUrl: '/api/raw-materials/search',
    apiProductsUrl: '/api/products/search',

    isMixOrder() {
        return $('#order_type').val() === 'MIX';
    },

    updateUIForMixOrder() {
        const isMix = this.isMixOrder();
        const $lineTypeHeader = $('#line_type_header');
        const $labelPrintHeader = $('#label_print_header');

        if (isMix) {
            $lineTypeHeader.removeClass('hidden');
            $labelPrintHeader.removeClass('hidden');
            $('#itemsTable tbody tr').each((i, tr) => {
                $(tr).find('.line-type-cell').removeClass('hidden');
                $(tr).find('.label-print-cell').removeClass('hidden');
            });
        } else {
            $lineTypeHeader.addClass('hidden');
            $labelPrintHeader.addClass('hidden');
            $('#itemsTable tbody tr').each((i, tr) => {
                $(tr).find('.line-type-cell').addClass('hidden');
                $(tr).find('.label-print-cell').addClass('hidden');
                $(tr).find('.line-type-select').val('');
                $(tr).find('[name*="[require_label_printing]"]').prop('checked', false);
            });
        }
    },

    // Update product select URL based on line_type (for MIX orders)
    getProductSelectUrl(tr) {
        const isMix = this.isMixOrder();
        if (!isMix) {
            const orderType = $('#order_type').val();
            return orderType === 'DLT' ? this.apiRawMaterialsUrl : this.apiProductsUrl;
        }

        // For MIX orders, check the line_type
        const lineType = $(tr).find('select.line-type-select').val();
        if (lineType === 'DLT') {
            return this.apiRawMaterialsUrl;
        } else {
            return this.apiProductsUrl;
        }
    },

    // Get order type for API calls
    getOrderTypeForApi(tr) {
        const isMix = this.isMixOrder();
        if (!isMix) {
            return $('#order_type').val();
        }

        // For MIX orders, use the line_type
        return $(tr).find('select.line-type-select').val() || '';
    },

    // Update PPCB and line_type visibility based on line_type
    updateLineTypeVisibility(tr) {
        const lineType = $(tr).find('select.line-type-select').val();
        const $ppcbSelect = $(tr).find('select.ppcb-select');
        const $requireLabelCheckbox = $(tr).find('[name*="[require_label_printing]"]');

        if (lineType === 'DLT') {
            // DLT: no PPCB, show require_label_printing
            $ppcbSelect.val('').prop('disabled', true).closest('td').addClass('opacity-50');
            $requireLabelCheckbox.prop('disabled', false).closest('td').removeClass('opacity-50');
        } else {
            // Other types: PPCB required, no require_label_printing
            $ppcbSelect.prop('disabled', false).closest('td').removeClass('opacity-50');
            $requireLabelCheckbox.prop('checked', false).prop('disabled', true).closest('td').addClass('opacity-50');
        }
    }
};
