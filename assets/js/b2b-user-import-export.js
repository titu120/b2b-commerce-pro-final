jQuery(function($){
    'use strict';
    
    // User import template download functionality
    window.showImportTemplate = function() {
        var template = "username,email,first_name,last_name,company_name,business_type,tax_id,role,groups\\n";
        template += "john_doe,john@company.com,John,Doe,ABC Company,Retail,123456789,b2b_customer,wholesale\\n";
        var blob = new Blob([template], {type: "text/csv"});
        var url = window.URL.createObjectURL(blob);
        var a = document.createElement("a");
        a.href = url;
        a.download = "b2b_users_template.csv";
        a.click();
        window.URL.revokeObjectURL(url);
    };
    
    // File upload validation for user import
    $('input[type="file"][name="csv_file"]').on('change', function() {
        var file = this.files[0];
        if (file) {
            var fileName = file.name.toLowerCase();
            var fileSize = file.size;
            var maxSize = 5 * 1024 * 1024; // 5MB
            
            // Validate file extension
            if (!fileName.endsWith('.csv') && !fileName.endsWith('.txt')) {
                alert('Invalid file type. Only CSV and TXT files are allowed.');
                this.value = '';
                return;
            }
            
            // Validate file size
            if (fileSize > maxSize) {
                alert('File too large. Maximum size is 5MB.');
                this.value = '';
                return;
            }
            
            // Show file info
            var fileInfo = $('<div class="file-info" style="margin-top: 5px; color: #666; font-size: 12px;"></div>');
            fileInfo.text('File selected: ' + file.name + ' (' + (fileSize / 1024).toFixed(1) + ' KB)');
            $(this).next('.file-info').remove();
            $(this).after(fileInfo);
        }
    });
    
    // Form submission validation for user import
    $('form').on('submit', function(e) {
        var csvFile = $('input[type="file"][name="csv_file"]')[0];
        if (csvFile && csvFile.files.length > 0) {
            var file = csvFile.files[0];
            var fileName = file.name.toLowerCase();
            
            // Final validation before submit
            if (!fileName.endsWith('.csv') && !fileName.endsWith('.txt')) {
                e.preventDefault();
                alert('Invalid file type. Only CSV and TXT files are allowed.');
                return false;
            }
        }
    });
    
    // User export functionality
    $('button[name="b2b_export_users"]').on('click', function(e) {
        // Add loading state
        $(this).prop('disabled', true).text('Exporting...');
        
        // Reset after a short delay to allow form submission
        setTimeout(function() {
            $('button[name="b2b_export_users"]').prop('disabled', false).text('Export Users');
        }, 2000);
    });
    
    // Import form validation
    $('form[enctype="multipart/form-data"]').on('submit', function(e) {
        var csvFile = $('input[type="file"][name="csv_file"]')[0];
        if (!csvFile || csvFile.files.length === 0) {
            e.preventDefault();
            alert('Please select a CSV file to import.');
            return false;
        }
        
        var file = csvFile.files[0];
        var fileName = file.name.toLowerCase();
        
        if (!fileName.endsWith('.csv') && !fileName.endsWith('.txt')) {
            e.preventDefault();
            alert('Invalid file type. Only CSV and TXT files are allowed.');
            return false;
        }
        
        // Add loading state
        $(this).find('button[type="submit"]').prop('disabled', true).text('Importing...');
    });
});
