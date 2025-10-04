jQuery(function($){
    'use strict';
    
    // CSV template download functionality
    window.downloadProductTemplate = function() {
        var template = "name,sku,description,short_description,regular_price,sale_price,categories,tags,stock_quantity,weight,length,width,height,image_url,show_quote_buttons\\n";
        template += b2b_csv_import.strings.sample_product + ",SKU001," + b2b_csv_import.strings.product_description + "," + b2b_csv_import.strings.short_description + ",100.00,80.00,Electronics,Sample,50,1.5,10,5,2,https://example.com/image.jpg,yes\\n";
        
        var blob = new Blob([template], {type: "text/csv"});
        var url = window.URL.createObjectURL(blob);
        var a = document.createElement("a");
        a.href = url;
        a.download = b2b_csv_import.strings.template_filename;
        a.click();
        window.URL.revokeObjectURL(url);
    };
    
    // File upload validation
    $('input[type="file"][accept=".csv"]').on('change', function() {
        var file = this.files[0];
        if (file) {
            var fileName = file.name.toLowerCase();
            var fileSize = file.size;
            var maxSize = 5 * 1024 * 1024; // 5MB
            
            // Validate file extension
            if (!fileName.endsWith('.csv') && !fileName.endsWith('.txt')) {
                alert(b2b_csv_import.strings.invalid_file_type);
                this.value = '';
                return;
            }
            
            // Validate file size
            if (fileSize > maxSize) {
                alert(b2b_csv_import.strings.file_too_large);
                this.value = '';
                return;
            }
            
            // Show file info
            var fileInfo = $('<div class="file-info" style="margin-top: 5px; color: #666; font-size: 12px;"></div>');
            fileInfo.text(b2b_csv_import.strings.file_selected + ': ' + file.name + ' (' + (fileSize / 1024).toFixed(1) + ' KB)');
            $(this).next('.file-info').remove();
            $(this).after(fileInfo);
        }
    });
    
    // Form submission validation
    $('form').on('submit', function(e) {
        var csvFile = $('input[type="file"][name="csv_file"]')[0];
        if (csvFile && csvFile.files.length > 0) {
            var file = csvFile.files[0];
            var fileName = file.name.toLowerCase();
            
            // Final validation before submit
            if (!fileName.endsWith('.csv') && !fileName.endsWith('.txt')) {
                e.preventDefault();
                alert(b2b_csv_import.strings.invalid_file_type);
                return false;
            }
        }
    });
});
