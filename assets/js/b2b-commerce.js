/**
 * B2B Commerce Frontend JavaScript
 * Free Version - Comprehensive B2B functionality
 */

jQuery(document).ready(function($) {
    'use strict';

    // Initialize B2B Commerce
    B2BCommerce.init();

    // B2B Quote Request Form
    $('.b2b-quote-form').on('submit', function(e) {
        e.preventDefault();
        
        var form = $(this);
        var button = form.find('button[type="submit"]');
        var originalText = button.text();
        
        // Show loading state
        button.text('Sending...').prop('disabled', true);
        
        var formData = new FormData(this);
        formData.append('action', 'b2b_quote_request');
        formData.append('nonce', b2b_ajax.quote_request_nonce);
        
        $.ajax({
            url: b2b_ajax.ajaxurl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    form.html('<div class="b2b-message success">' + response.data + '</div>');
                } else {
                    form.html('<div class="b2b-message error">' + response.data + '</div>');
                }
            },
            error: function() {
                form.html('<div class="b2b-message error">An error occurred. Please try again.</div>');
            },
            complete: function() {
                button.text(originalText).prop('disabled', false);
                form.data('submitting', false); // Reset submission flag
            }
        });
    });

    // B2B Product Inquiry Form
    $('.b2b-inquiry-form').on('submit', function(e) {
        e.preventDefault();
        
        var form = $(this);
        var button = form.find('button[type="submit"]');
        var originalText = button.text();
        
        // Show loading state
        button.text('Sending...').prop('disabled', true);
        
        var formData = new FormData(this);
        formData.append('action', 'b2b_product_inquiry');
        formData.append('nonce', b2b_ajax.product_inquiry_nonce);
        
        $.ajax({
            url: b2b_ajax.ajaxurl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    form.html('<div class="b2b-message success">' + response.data + '</div>');
                } else {
                    form.html('<div class="b2b-message error">' + response.data + '</div>');
                }
            },
            error: function() {
                form.html('<div class="b2b-message error">An error occurred. Please try again.</div>');
            },
            complete: function() {
                button.text(originalText).prop('disabled', false);
                form.data('submitting', false); // Reset submission flag
            }
        });
    });

    // Real-time username and email validation
    $('.b2b-registration-form').on('blur', 'input[name="user_login"]', function() {
        var username = $(this).val().trim();
        var field = $(this);
        
        if (username.length > 0) {
            checkUsernameExists(username, field);
        } else {
            field.siblings('.username-feedback').remove();
        }
    });
    
    $('.b2b-registration-form').on('blur', 'input[name="user_email"]', function() {
        var email = $(this).val().trim();
        var field = $(this);
        
        if (email.length > 0 && isValidEmail(email)) {
            checkEmailExists(email, field);
        } else {
            field.siblings('.email-feedback').remove();
        }
    });
    
    // Username existence check function
    function checkUsernameExists(username, field) {
        var feedback = field.siblings('.username-feedback');
        if (feedback.length === 0) {
            feedback = $('<div class="username-feedback" style="margin-top: 5px; font-size: 12px;"></div>');
            field.after(feedback);
        }
        
        feedback.html('⏳ Checking username...').removeClass('error success');
        
        $.ajax({
            url: b2b_ajax.ajaxurl,
            type: 'POST',
            data: {
                action: 'b2b_check_username',
                username: username,
                nonce: b2b_ajax.nonce
            },
            success: function(response) {
                if (response.success) {
                    if (response.data.exists) {
                        feedback.html('❌ Username already exists').removeClass('success').addClass('error');
                        field.addClass('error');
                    } else {
                        feedback.html('✅ Username available').removeClass('error').addClass('success');
                        field.removeClass('error');
                    }
                } else {
                    feedback.html('⚠️ Could not check username').removeClass('success error');
                }
            },
            error: function() {
                feedback.html('⚠️ Error checking username').removeClass('success error');
            }
        });
    }
    
    // Email existence check function
    function checkEmailExists(email, field) {
        var feedback = field.siblings('.email-feedback');
        if (feedback.length === 0) {
            feedback = $('<div class="email-feedback" style="margin-top: 5px; font-size: 12px;"></div>');
            field.after(feedback);
        }
        
        feedback.html('⏳ Checking email...').removeClass('error success');
        
        $.ajax({
            url: b2b_ajax.ajaxurl,
            type: 'POST',
            data: {
                action: 'b2b_check_email',
                email: email,
                nonce: b2b_ajax.nonce
            },
            success: function(response) {
                if (response.success) {
                    if (response.data.exists) {
                        feedback.html('❌ Email already exists').removeClass('success').addClass('error');
                        field.addClass('error');
                    } else {
                        feedback.html('✅ Email available').removeClass('error').addClass('success');
                        field.removeClass('error');
                    }
                } else {
                    feedback.html('⚠️ Could not check email').removeClass('success error');
                }
            },
            error: function() {
                feedback.html('⚠️ Error checking email').removeClass('success error');
            }
        });
    }

    // B2B Registration Form
    $('.b2b-registration-form').on('submit', function(e) {
        e.preventDefault();
        
        var form = $(this);
        var button = form.find('button[type="submit"]');
        var originalText = button.text();
        
        // Clear previous error messages
        form.find('.b2b-message').remove();
        
        // Basic validation
        var requiredFields = form.find('[required]');
        var isValid = true;
        var errors = [];
        
        requiredFields.each(function() {
            var field = $(this);
            var value = field.val().trim();
            
            if (!value) {
                field.addClass('error');
                isValid = false;
                errors.push(field.attr('name') + ' is required');
            } else {
                field.removeClass('error');
                
                // Password validation - only for new registrations
                if (field.attr('name') === 'user_password') {
                    // Get minimum password length from settings (default to 6)
                    var minPasswordLength = parseInt(form.data('min-password-length')) || 6;
                    
                    if (value.length < minPasswordLength) {
                        // Check if username or email already exists (existing user)
                        var usernameExists = form.find('.username-feedback').hasClass('error');
                        var emailExists = form.find('.email-feedback').hasClass('error');
                        
                        // Also check if username/email fields have "available" feedback (meaning they don't exist)
                        var usernameAvailable = form.find('.username-feedback').hasClass('success');
                        var emailAvailable = form.find('.email-feedback').hasClass('success');
                        
                        // Only show password length error for new users (when username/email are available)
                        if (usernameAvailable && emailAvailable) {
                            field.addClass('error');
                            isValid = false;
                            errors.push('Password must be at least ' + minPasswordLength + ' characters long');
                        } else {
                            // Remove error class if it was previously added
                            field.removeClass('error');
                        }
                    } else {
                        // Remove error class if password meets length requirement
                        field.removeClass('error');
                    }
                }
                
                // Email validation
                if (field.attr('name') === 'user_email' && !isValidEmail(value)) {
                    field.addClass('error');
                    isValid = false;
                    errors.push('Please enter a valid email address');
                }
            }
        });
        
        // Password confirmation validation
        var password = form.find('[name="user_password"]').val();
        var confirmPassword = form.find('[name="user_password_confirm"]').val();
        if (password !== confirmPassword) {
            form.find('[name="user_password_confirm"]').addClass('error');
            isValid = false;
            errors.push('Passwords do not match');
        }
        
        // Check for existing username/email errors
        var usernameFeedback = form.find('.username-feedback.error');
        var emailFeedback = form.find('.email-feedback.error');
        if (usernameFeedback.length > 0) {
            isValid = false;
            errors.push('Username already exists');
        }
        if (emailFeedback.length > 0) {
            isValid = false;
            errors.push('Email already exists');
        }
        
        if (!isValid) {
            var errorHtml = '<div class="b2b-message notice-error"><p>❌ ' + errors.join('<br>') + '</p></div>';
            form.prepend(errorHtml);
            return;
        }
        
        // PREVENT MULTIPLE SUBMISSIONS
        if (form.data('submitting')) {
            console.log('B2B: Form already submitting, ignoring duplicate submission');
            return;
        }
        form.data('submitting', true);
        
        // Show loading state
        button.text('Creating Account...').prop('disabled', true);
        
        var formData = new FormData(form[0]);
        formData.append('action', 'b2b_register_user');
        // Get nonce from the form field
        var nonce = form.find('input[name="b2b_registration_nonce"]').val();
        formData.append('nonce', nonce);
        
        $.ajax({
            url: b2b_ajax.ajaxurl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    form.html('<div class="b2b-message success">' + response.data + '</div>');
                } else {
                    form.html('<div class="b2b-message error">' + response.data + '</div>');
                }
            },
            error: function() {
                form.html('<div class="b2b-message error">An error occurred. Please try again.</div>');
            },
            complete: function() {
                button.text(originalText).prop('disabled', false);
                form.data('submitting', false); // Reset submission flag
            }
        });
    });

    // Password visibility toggle
    $('.password-toggle').on('click', function() {
        var button = $(this);
        var targetId = button.data('target');
        var input = $('#' + targetId);
        var icon = button.find('.eye-icon');
        
        if (input.attr('type') === 'password') {
            input.attr('type', 'text');
            icon.removeClass('show').addClass('hide');
            button.attr('title', 'Hide Password');
        } else {
            input.attr('type', 'password');
            icon.removeClass('hide').addClass('show');
            button.attr('title', 'Show Password');
        }
    });

    // Real-time password validation
    $('.b2b-registration-form input[name="user_password"]').on('input', function() {
        var field = $(this);
        var form = field.closest('form');
        var value = field.val();
        var minPasswordLength = parseInt(form.data('min-password-length')) || 6;
        
        if (value.length < minPasswordLength) {
            // Check if username or email are available (new user)
            var usernameAvailable = form.find('.username-feedback').hasClass('success');
            var emailAvailable = form.find('.email-feedback').hasClass('success');
            
            // Only show error for new users
            if (usernameAvailable && emailAvailable) {
                field.addClass('error');
            } else {
                field.removeClass('error');
            }
        } else {
            field.removeClass('error');
        }
    });

    // Quote request functionality
    $(document).on('click', '.b2b-quote-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        var $this = $(this);
        var quoteForm = $this.siblings('.b2b-quote-form');
        var inquiryForm = $this.siblings('.b2b-inquiry-form');
        
        console.log('Quote button clicked');
        console.log('Quote form visible:', quoteForm.is(':visible'));
        
        // Close inquiry form if open
        if (inquiryForm.is(':visible')) {
            inquiryForm.fadeOut(300);
        }
        
        // Toggle quote form
        if (quoteForm.is(':visible')) {
            quoteForm.fadeOut(300);
        } else {
            // Small delay to ensure proper state
            setTimeout(function() {
                quoteForm.fadeIn(300);
            }, 50);
        }
    });

    $(document).on('click', '.submit-quote', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        // Prevent multiple submissions
        if ($(this).hasClass('submitting')) {
            return;
        }
        
        var $this = $(this);
        $this.addClass('submitting').prop('disabled', true);
        
        var form = $this.closest('.b2b-quote-form');
        var productId = form.siblings('.b2b-quote-btn').data('product-id');
        var email = form.find('input[name="quote_email"]').val();
        var quantity = form.find('input[name="quote_qty"]').val();
        var message = form.find('textarea[name="quote_message"]').val();

        if (!email) {
            alert('Please enter your email address');
            $this.removeClass('submitting').prop('disabled', false);
            return;
        }

        if (!quantity || quantity < 1) {
            alert('Please enter a valid quantity');
            $this.removeClass('submitting').prop('disabled', false);
            return;
        }

        var data = {
            action: 'b2b_quote_request',
            product_id: productId,
            email: email,
            quantity: quantity,
            message: message,
            nonce: b2b_ajax.nonce
        };

        $.post(b2b_ajax.ajaxurl, data, function(response) {
            if (response.success) {
                alert('Quote request submitted successfully!');
                form.fadeOut(300);
                form.find('input, textarea').val('');
            } else {
                alert('Error: ' + response.data);
            }
        }).always(function() {
            // Re-enable button after request completes
            $this.removeClass('submitting').prop('disabled', false);
        });
    });

    $(document).on('click', '.cancel-quote', function() {
        $(this).closest('.b2b-quote-form').fadeOut(300);
    });

    // Product Inquiry functionality
    $(document).on('click', '.b2b-inquiry-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        var $this = $(this);
        var inquiryForm = $this.siblings('.b2b-inquiry-form');
        var quoteForm = $this.siblings('.b2b-quote-form');
        
        console.log('Inquiry button clicked');
        console.log('Inquiry form visible:', inquiryForm.is(':visible'));
        
        // Close quote form if open
        if (quoteForm.is(':visible')) {
            quoteForm.fadeOut(300);
        }
        
        // Toggle inquiry form
        if (inquiryForm.is(':visible')) {
            inquiryForm.fadeOut(300);
        } else {
            // Small delay to ensure proper state
            setTimeout(function() {
                inquiryForm.fadeIn(300);
            }, 50);
        }
    });

    $(document).on('click', '.submit-inquiry', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        // Prevent multiple submissions
        if ($(this).hasClass('submitting')) {
            return;
        }
        
        var $this = $(this);
        $this.addClass('submitting').prop('disabled', true);
        
        var form = $this.closest('.b2b-inquiry-form');
        var productId = form.siblings('.b2b-inquiry-btn').data('product-id');
        var email = form.find('input[name="inquiry_email"]').val();
        var message = form.find('textarea[name="inquiry_message"]').val();

        if (!email || !message) {
            alert('Please fill in all required fields.');
            $this.removeClass('submitting').prop('disabled', false);
            return;
        }

        var data = {
            action: 'b2b_product_inquiry',
            product_id: productId,
            email: email,
            message: message,
            nonce: b2b_ajax.nonce
        };

        $.post(b2b_ajax.ajaxurl, data, function(response) {
            if (response.success) {
                alert('Inquiry submitted successfully!');
                form.fadeOut(300);
                form.find('input, textarea').val('');
            } else {
                alert('Error: ' + response.data);
            }
        }).always(function() {
            // Re-enable button after request completes
            $this.removeClass('submitting').prop('disabled', false);
        });
    });

    $(document).on('click', '.cancel-inquiry', function() {
        $(this).closest('.b2b-inquiry-form').fadeOut(300);
    });

    // Bulk pricing calculator functionality
    $(document).on('click', '.calculate-bulk-price', function() {
        var calculator = $(this).closest('.b2b-bulk-calculator');
        var quantity = calculator.find('.bulk-qty-input').val();
        var productId = calculator.data('product-id');

        if (!quantity || quantity < 1) {
            alert('Please enter a valid quantity');
            return;
        }

        var data = {
            action: 'b2b_calculate_bulk_price',
            product_id: productId,
            quantity: quantity,
            nonce: b2b_ajax.nonce
        };

        $.post(b2b_ajax.ajaxurl, data, function(response) {
            if (response.success) {
                calculator.find('.bulk-price-display').html(
                    'Unit Price: ' + response.data.unit_price + '<br>' +
                    'Total Price: ' + response.data.total_price + '<br>' +
                    'Discount: ' + response.data.discount
                );
            } else {
                alert('Error: ' + response.data);
            }
        });
    });

    // Close forms
    $('.b2b-close-form').on('click', function(e) {
        e.preventDefault();
        $(this).closest('.b2b-form').slideUp();
    });

    // B2B User Management
    $('.b2b-approve-user').on('click', function(e) {
        e.preventDefault();
        var userId = $(this).data('user-id');
        var button = $(this);
        var originalText = button.text();
        
        if (!confirm('Are you sure you want to approve this user?')) {
            return;
        }
        
        button.text('Approving...').prop('disabled', true);
        
        $.ajax({
            url: b2b_ajax.ajaxurl,
            type: 'POST',
            data: {
                action: 'b2b_approve_user',
                user_id: userId,
                nonce: b2b_ajax.nonce
            },
            success: function(response) {
                if (response.success) {
                    button.closest('tr').fadeOut();
                    B2BCommerce.showMessage('User approved successfully!', 'success');
                } else {
                    B2BCommerce.showMessage('Error: ' + response.data, 'error');
                }
            },
            error: function() {
                B2BCommerce.showMessage('An error occurred. Please try again.', 'error');
            },
            complete: function() {
                button.text(originalText).prop('disabled', false);
                form.data('submitting', false); // Reset submission flag
            }
        });
    });

    $('.b2b-reject-user').on('click', function(e) {
        e.preventDefault();
        var userId = $(this).data('user-id');
        var button = $(this);
        var originalText = button.text();
        
        if (!confirm('Are you sure you want to reject this user?')) {
            return;
        }
        
        button.text('Rejecting...').prop('disabled', true);
        
        $.ajax({
            url: b2b_ajax.ajaxurl,
            type: 'POST',
            data: {
                action: 'b2b_reject_user',
                user_id: userId,
                nonce: b2b_ajax.nonce
            },
            success: function(response) {
                if (response.success) {
                    button.closest('tr').fadeOut();
                    B2BCommerce.showMessage('User rejected successfully!', 'success');
                } else {
                    B2BCommerce.showMessage('Error: ' + response.data, 'error');
                }
            },
            error: function() {
                B2BCommerce.showMessage('An error occurred. Please try again.', 'error');
            },
            complete: function() {
                button.text(originalText).prop('disabled', false);
                form.data('submitting', false); // Reset submission flag
            }
        });
    });

    // B2B Pricing Rules Management
    $('.b2b-save-pricing-rule').on('click', function(e) {
        e.preventDefault();
        var form = $(this).closest('form');
        var button = $(this);
        var originalText = button.text();
        
        button.text('Saving...').prop('disabled', true);
        
        var formData = new FormData(form[0]);
        formData.append('action', 'b2b_save_pricing_rule');
        formData.append('nonce', b2b_ajax.nonce);
        
        $.ajax({
            url: b2b_ajax.ajaxurl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    B2BCommerce.showMessage('Pricing rule saved successfully!', 'success');
                    form[0].reset();
                } else {
                    B2BCommerce.showMessage('Error: ' + response.data, 'error');
                }
            },
            error: function() {
                B2BCommerce.showMessage('An error occurred. Please try again.', 'error');
            },
            complete: function() {
                button.text(originalText).prop('disabled', false);
                form.data('submitting', false); // Reset submission flag
            }
        });
    });

    $('.b2b-delete-pricing-rule').on('click', function(e) {
        e.preventDefault();
        var ruleId = $(this).data('rule-id');
        var button = $(this);
        var originalText = button.text();
        
        if (!confirm('Are you sure you want to delete this pricing rule?')) {
            return;
        }
        
        button.text('Deleting...').prop('disabled', true);
        
        $.ajax({
            url: b2b_ajax.ajaxurl,
            type: 'POST',
            data: {
                action: 'b2b_delete_pricing_rule',
                rule_id: ruleId,
                nonce: b2b_ajax.nonce
            },
            success: function(response) {
                if (response.success) {
                    button.closest('tr').fadeOut();
                    B2BCommerce.showMessage('Pricing rule deleted successfully!', 'success');
                } else {
                    B2BCommerce.showMessage('Error: ' + response.data, 'error');
                }
            },
            error: function() {
                B2BCommerce.showMessage('An error occurred. Please try again.', 'error');
            },
            complete: function() {
                button.text(originalText).prop('disabled', false);
                form.data('submitting', false); // Reset submission flag
            }
        });
    });

    // B2B Export Data
    $('.b2b-export-data').on('click', function(e) {
        e.preventDefault();
        var type = $(this).data('type');
        var button = $(this);
        var originalText = button.text();
        
        button.text('Exporting...').prop('disabled', true);
        
        $.ajax({
            url: b2b_ajax.ajaxurl,
            type: 'POST',
            data: {
                action: 'b2b_export_data',
                type: type,
                nonce: b2b_ajax.nonce
            },
            success: function(response) {
                if (response.success) {
                    // Create and download CSV file
                    var blob = new Blob([response.data], {type: 'text/csv'});
                    var url = window.URL.createObjectURL(blob);
                    var a = document.createElement('a');
                    a.href = url;
                    a.download = 'b2b_' + type + '_' + new Date().toISOString().slice(0,10) + '.csv';
                    a.click();
                    window.URL.revokeObjectURL(url);
                    B2BCommerce.showMessage('Data exported successfully!', 'success');
                } else {
                    B2BCommerce.showMessage('Error: ' + response.data, 'error');
                }
            },
            error: function() {
                B2BCommerce.showMessage('An error occurred. Please try again.', 'error');
            },
            complete: function() {
                button.text(originalText).prop('disabled', false);
                form.data('submitting', false); // Reset submission flag
            }
        });
    });


    // Initialize tooltips if available
    if (typeof $.fn.tooltip === 'function') {
        $('[data-tooltip]').tooltip();
    }

    // Initialize select2 if available
    if (typeof $.fn.select2 === 'function') {
        $('.b2b-select2').select2({
            placeholder: 'Select an option...',
            allowClear: true
        });
    }

    // Initialize data tables if available
    if (typeof $.fn.DataTable === 'function') {
        $('.b2b-data-table').DataTable({
            pageLength: 25,
            responsive: true,
            order: [[0, 'desc']]
        });
    }
});

// Global B2B Commerce functions
window.B2BCommerce = {
    init: function() {
        console.log('B2B Commerce initialized');
        this.bindEvents();
    },
    
    bindEvents: function() {
        // Additional event bindings can be added here
    },
    
    showMessage: function(message, type) {
        type = type || 'info';
        var messageHtml = '<div class="b2b-message ' + type + '">' + message + '</div>';
        $('body').prepend(messageHtml);
        
        setTimeout(function() {
            $('.b2b-message').fadeOut(function() {
                $(this).remove();
            });
        }, 5000);
    },
    
    formatPrice: function(price) {
        if (typeof wc_price === 'function') {
            return wc_price(price);
        }
        return '$' + parseFloat(price).toFixed(2);
    },
    
    validateEmail: function(email) {
        var re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return re.test(email);
    },
    
    formatDate: function(date) {
        var d = new Date(date);
        return d.toLocaleDateString();
    },
    
    formatCurrency: function(amount, currency) {
        currency = currency || 'USD';
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: currency
        }).format(amount);
    },
    
    // Email validation function
    isValidEmail: function(email) {
        var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test(email);
    }
};


// Make isValidEmail available globally
function isValidEmail(email) {
    return B2BCommerce.isValidEmail(email);
}