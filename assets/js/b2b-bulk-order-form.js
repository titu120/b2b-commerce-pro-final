jQuery(function($){
    'use strict';
    
    // Add new row functionality
    $('#b2b-add-row').on('click', function(){
        var searchPlaceholder = b2b_bulk_order.strings.search_placeholder;
        var qtyPlaceholder = b2b_bulk_order.strings.qty_placeholder;
        $('#b2b-bulk-products').append('<div class="b2b-bulk-row"><input type="text" class="b2b-product-search" name="product_search[]" placeholder="' + searchPlaceholder + '" autocomplete="off"><input type="number" name="product_qty[]" min="1" value="1" placeholder="' + qtyPlaceholder + '"></div>');
    });
    
    // Product search functionality
    $(document).on('input', '.b2b-product-search', function(){
        var input = $(this);
        var term = input.val();
        
        if (term.length < 2) {
            input.nextAll('.b2b-search-list').remove();
            return;
        }
        
        $.get(b2b_ajax.ajaxurl, {
            action: 'b2b_bulk_product_search', 
            term: term,
            _wpnonce: b2b_ajax.nonce
        }, function(res){
            if(res.data && res.data.length){
                var list = $('<ul class="b2b-search-list"></ul>');
                $.each(res.data, function(i, p){
                    list.append('<li data-id="'+p.id+'">'+p.text+'</li>');
                });
                input.nextAll('.b2b-search-list').remove();
                input.after(list);
            } else {
                input.nextAll('.b2b-search-list').remove();
            }
        }).fail(function() {
            input.nextAll('.b2b-search-list').remove();
        });
    });
    
    // Product selection functionality
    $(document).on('click', '.b2b-search-list li', function(){
        var id = $(this).data('id');
        var text = $(this).text();
        var input = $(this).closest('.b2b-bulk-row').find('.b2b-product-search');
        input.val(text);
        input.data('product-id', id);
        $(this).parent().remove();
        $('<input type="hidden" name="product_id[]" value="'+id+'">').insertAfter(input);
    });
    
    // Close search list when clicking outside
    $(document).on('click', function(e) {
        if (!$(e.target).closest('.b2b-product-search, .b2b-search-list').length) {
            $('.b2b-search-list').remove();
        }
    });
});
