jQuery(function($){
    console.log('B2B Bulk Order Interface Initialized');
    
    // Initialize interface
    initializeInterface();
    
    // Initialize interface function
    function initializeInterface() {
        // Get currency symbol dynamically (already escaped in CurrencyHelper)
        const currencySymbol = b2b_ajax.currency_symbol || '$';
        
        // Reset all counters to show dashes initially
        updateAllCounters('-', '-', '-');
        
        // Disable add to cart button initially
        $('.b2b-add-to-cart-btn').prop('disabled', true);
        
        // Clear any stored products
        window.b2bCSVProducts = [];
        
        // Store currency symbol globally
        window.b2bCurrencySymbol = currencySymbol;
        
        console.log('Interface initialized with currency:', currencySymbol);
    }
    
    // CSV file upload and processing
    $('#b2b-csv-upload').on('change', function() {
        const file = this.files[0];
        if (!file) return;
        
        console.log('CSV file selected:', file.name);
        
        // Show filename and file info
        $(this).siblings('.b2b-file-label').find('span').text(file.name);
        
        // Show file size and type
        const fileSize = (file.size / 1024).toFixed(2);
        const fileInfo = `${file.name} (${fileSize} KB)`;
        console.log('File info:', fileInfo);
        
        // Update interface to show processing
        updateFileStatus(b2b_ajax.strings.processing_file, 'info');
        
        // Process CSV file
        processCSVFile(file);
    });
    
    // Process CSV file function
    function processCSVFile(file) {
        console.log('Processing CSV file...');
        
        const reader = new FileReader();
        
        reader.onload = function(e) {
            try {
                const csvData = e.target.result;
                console.log('CSV data loaded, length:', csvData.length);
                
                const products = parseCSV(csvData);
                console.log('Parsed products:', products);
                
                if (products.length > 0) {
                    // Update order summary
                    updateOrderSummary(products);
                    // Enable add to cart button
                    $('.b2b-add-to-cart-btn').prop('disabled', false);
                    updateFileStatus(b2b_ajax.strings.successfully_loaded + ' ' + products.length + ' ' + b2b_ajax.strings.products, 'success');
                    console.log('CSV processed successfully');
                } else {
                    updateFileStatus(b2b_ajax.strings.no_valid_products, 'error');
                    console.log('No valid products found');
                }
            } catch (error) {
                console.error('CSV processing error:', error);
                updateFileStatus(b2b_ajax.strings.error_processing_csv + ' ' + error.message, 'error');
            }
        };
        
        reader.onerror = function() {
            console.error('File reading error');
            updateFileStatus(b2b_ajax.strings.error_reading_csv, 'error');
        };
        
        reader.readAsText(file);
    }
    
    // Parse CSV data
    function parseCSV(csvText) {
        const lines = csvText.split('\n');
        const products = [];
        
        console.log('CSV lines:', lines.length);
        
        // Skip header row and process data
        for (let i = 1; i < lines.length; i++) {
            const line = lines[i].trim();
            if (!line) continue;
            
            const columns = line.split(',').map(col => col.trim().replace(/"/g, ''));
            console.log('Line', i, 'columns:', columns);
            
            if (columns.length >= 2) {
                const sku = columns[0];
                const quantity = parseInt(columns[1]) || 1;
                
                if (sku && quantity > 0) {
                    products.push({
                        sku: sku,
                        quantity: quantity
                    });
                    console.log('Added product:', sku, 'qty:', quantity);
                }
            }
        }
        
        return products;
    }
    
    // Update order summary with CSV data
    function updateOrderSummary(products) {
        const totalProducts = products.length;
        const totalQuantity = products.reduce((sum, product) => sum + product.quantity, 0);
        
        console.log('Updating summary - Products:', totalProducts, 'Quantity:', totalQuantity);
        
        // Update all counters with proper formatting
        updateCountersFormatted(totalProducts, totalQuantity);
        
        // Display product list
        displayProductList(products);
        
        // Store products data for cart
        window.b2bCSVProducts = products;
        
        console.log('Summary updated successfully');
    }
    
    // Display product list
    function displayProductList(products) {
        const productListSection = $('#b2b-product-list-section');
        const productListItems = $('#b2b-product-list-items');
        
        if (products.length === 0) {
            productListSection.hide();
            return;
        }
        
        // Show the product list section
        productListSection.show();
        
        // Clear existing items
        productListItems.empty();
        
        // Add each product to the list
        products.forEach((product, index) => {
            const productRow = `
                <div class="b2b-product-list-item">
                    <span class="b2b-product-sku">${product.sku}</span>
                    <span class="b2b-product-qty">${product.quantity}</span>
                    <span class="b2b-product-price">${window.b2bCurrencySymbol || '$'}${(product.quantity * 10).toFixed(2)}</span>
                </div>
            `;
            productListItems.append(productRow);
        });
        
        console.log('Product list displayed with', products.length, 'products');
    }
    
    // Update all counters function
    function updateAllCounters(products, quantity, total) {
        // Update header stats
        $('#b2b-product-count').text(products);
        $('#b2b-total-qty').text(quantity);
        
        // Update order summary
        $('#b2b-summary-products').text(products);
        $('#b2b-summary-qty').text(quantity);
        $('#b2b-summary-total').text(total);
        
        console.log('Counters updated:', {products, quantity, total});
    }
    
    // Update counters with proper formatting
    function updateCountersFormatted(products, quantity) {
        const currencySymbol = window.b2bCurrencySymbol || '$';
        const total = products > 0 ? currencySymbol + (quantity * 10).toFixed(2) : '-';
        
        updateAllCounters(products, quantity, total);
    }
    
    // Handle Add All to Cart button
    $('.b2b-add-to-cart-btn').on('click', function(e) {
        e.preventDefault();
        console.log('Add to cart button clicked');
        
        if (window.b2bCSVProducts && window.b2bCSVProducts.length > 0) {
            addCSVProductsToCart(window.b2bCSVProducts);
        } else {
            alert(b2b_ajax.strings.no_products_loaded);
        }
    });
    
    // Add CSV products to cart
    function addCSVProductsToCart(products) {
        console.log('Adding products to cart:', products);
        
        // Show loading state
        $('.b2b-add-to-cart-btn').prop('disabled', true).text(b2b_ajax.strings.adding_to_cart);
        
        // Simulate adding to cart
        setTimeout(() => {
            alert(b2b_ajax.strings.successfully_added + ' ' + products.length + ' ' + b2b_ajax.strings.products_to_cart);
            
            // Reset interface
            $('.b2b-add-to-cart-btn').prop('disabled', false).text(b2b_ajax.strings.add_all_to_cart);
            $('#b2b-csv-upload').val('');
            $('.b2b-file-label span').text(b2b_ajax.strings.choose_csv_file);
            
            // Clear summary
            updateAllCounters('-', '-', '-');
            
            // Hide product list
            $('#b2b-product-list-section').hide();
            
            // Clear stored products
            window.b2bCSVProducts = [];
            
            console.log('Cart reset completed');
        }, 1000);
    }
    
    // Clear all products
    $('#b2b-clear-all').on('click', function(){
        console.log('Clear all button clicked');
        
        // Clear CSV file
        $('#b2b-csv-upload').val('');
        $('.b2b-file-label span').text(b2b_ajax.strings.choose_csv_file);
        
        // Reset all counters
        updateAllCounters('-', '-', '-');
        
        // Hide product list
        $('#b2b-product-list-section').hide();
        
        // Disable add to cart button
        $('.b2b-add-to-cart-btn').prop('disabled', true);
        
        // Clear stored products
        window.b2bCSVProducts = [];
        
        alert(b2b_ajax.strings.all_products_cleared);
        console.log('Clear all completed');
    });
    
    // Update file status and show messages
    function updateFileStatus(message, type = 'info') {
        const responseDiv = $('.b2b-bulk-order-response');
        const statusClass = type === 'error' ? 'error' : (type === 'success' ? 'success' : 'info');
        
        responseDiv.html(`<div class="b2b-status-message ${statusClass}">${message}</div>`);
        
        // Auto-hide success messages after 3 seconds
        if (type === 'success') {
            setTimeout(() => {
                responseDiv.empty();
            }, 3000);
        }
    }
    
    // Download CSV template
    $('.b2b-csv-template').on('click', function(e) {
        e.preventDefault();
        console.log('Downloading CSV template');
        
        // Create CSV template content
        const csvContent = 'SKU,Quantity\nABC123,5\nXYZ789,2\nDEF456,10';
        const blob = new Blob([csvContent], { type: 'text/csv' });
        const url = window.URL.createObjectURL(blob);
        
        // Create download link
        const a = document.createElement('a');
        a.href = url;
        a.download = 'bulk_order_template.csv';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.URL.revokeObjectURL(url);
        
        updateFileStatus(b2b_ajax.strings.csv_template_downloaded, 'success');
        console.log('CSV template downloaded');
    });
});
