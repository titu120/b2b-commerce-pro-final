/**
 * B2B Commerce Admin JavaScript
 * Extracted from AdminPanel.php inline scripts
 */

jQuery(document).ready(function($) {
    'use strict';

    // User Delete Function - Extracted from AdminPanel.php
    window.b2bDeleteUser = function(userId, nonce) {
        if (!confirm("Are you sure you want to delete this user? This action cannot be undone.")) {
            return;
        }
        
        // Show loading state
        const button = event.target;
        const originalText = button.innerHTML;
        button.innerHTML = "<span class='icon dashicons dashicons-update'></span>Deleting...";
        button.disabled = true;
        
        // Make AJAX request
        fetch(ajaxurl, {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded",
            },
            body: "action=b2b_delete_user&user_id=" + userId + "&nonce=" + nonce
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Remove the row from table
                const row = button.closest("tr");
                row.remove();
                
                // Show success message
                alert("User deleted successfully!");
            } else {
                // Show error message
                alert("Error: " + (data.data || "Failed to delete user"));
                
                // Restore button
                button.innerHTML = originalText;
                button.disabled = false;
            }
        })
        .catch(error => {
            console.error("Error:", error);
            alert("An error occurred while deleting the user.");
            
            // Restore button
            button.innerHTML = originalText;
            button.disabled = false;
        });
    };

    // Modal Functions - Extracted from AdminPanel.php
    window.openEditModal = function(id, role, type, price, minQty, productId) {
        document.getElementById("edit_rule_id").value = id;
        document.getElementById("edit_role").value = role;
        document.getElementById("edit_type").value = type;
        document.getElementById("edit_price").value = price;
        document.getElementById("edit_min_qty").value = minQty;
        document.getElementById("edit_product_id").value = productId;

        document.getElementById("editModal").style.display = "block";
    };

    window.closeEditModal = function() {
        document.getElementById("editModal").style.display = "none";
    };

    // Close modal when clicking outside
    window.onclick = function(event) {
        var modal = document.getElementById("editModal");
        if (event.target == modal) {
            modal.style.display = "none";
        }
    };

    // Quote Action Functions - Extracted from AdminPanel.php
    $(".b2b-quote-action").on("click", function() {
        var $btn = $(this);
        if ($btn.hasClass("processing")) {
            return false;
        }

        var index = $btn.data("index");
        var action = $btn.data("action");
        var confirmText = action === "approve" ? "Are you sure you want to approve this quote?" : "Are you sure you want to decline this quote?";

        if (!confirm(confirmText)) {
            return false;
        }

        $btn.addClass("processing").text("Processing...");

        $.ajax({
            url: ajaxurl,
            type: "POST",
            data: {
                action: "b2b_update_quote_ajax",
                quote_index: index,
                status: action + "d", // approved or declined
                nonce: b2b_ajax.quote_update_nonce || ""
            },
            success: function(response) {
                if (response.success) {
                    // Show success message
                    var notice = $("<div class=\"notice notice-success is-dismissible\"><p><strong>Success!</strong> " + response.data.message + "</p></div>");
                    $(".b2b-admin-header").after(notice);

                    // Update the status in the table
                    $btn.closest("tr").find("td:nth-child(6)").text(response.data.status.charAt(0).toUpperCase() + response.data.status.slice(1));

                    // Remove the buttons or disable them
                    $btn.closest("td").html("<span class=\"b2b-status-badge b2b-status-" + response.data.status + "\">" + response.data.status.charAt(0).toUpperCase() + response.data.status.slice(1) + "</span>");
                } else {
                    alert("Error: " + response.data);
                }
            },
            error: function() {
                alert("Error: Failed to update quote. Please try again.");
            },
            complete: function() {
                $btn.removeClass("processing").text(action === "approve" ? "Approve" : "Decline");
            }
        });
    });

    // Quote Delete Function
    $(".b2b-delete-quote").on("click", function() {
        var $btn = $(this);
        if ($btn.hasClass("processing")) {
            return false;
        }

        var index = $btn.data("index");

        if (!confirm("Are you sure you want to delete this quote? This action cannot be undone.")) {
            return false;
        }

        $btn.addClass("processing").text("Deleting...");

        $.ajax({
            url: ajaxurl,
            type: "POST",
            data: {
                action: "b2b_delete_quote_ajax",
                quote_index: index,
                nonce: b2b_ajax.quote_delete_nonce || ""
            },
            success: function(response) {
                if (response.success) {
                    // Show success message
                    var notice = $("<div class=\"notice notice-success is-dismissible\"><p><strong>Success!</strong> Quote has been deleted.</p></div>");
                    $(".b2b-admin-header").after(notice);

                    // Remove the entire row
                    $btn.closest("tr").fadeOut(300, function() {
                        $(this).remove();
                    });
                } else {
                    alert("Error: " + response.data);
                }
            },
            error: function() {
                alert("Error: Failed to delete quote. Please try again.");
            },
            complete: function() {
                $btn.removeClass("processing").text("Delete");
            }
        });
    });

    // Inquiry Response Functions - Extracted from AdminPanel.php
    $(".b2b-respond-btn").on("click", function(){
        var index = $(this).data("index");
        $("#inquiry_index").val(index);
        $("#inquiry_status").val("responded");
        $("#b2b-response-modal").show();
    });

    $(".b2b-view-response-btn").on("click", function(){
        var index = $(this).data("index");
        var response = $(this).data("response");
        var respondedDate = $(this).data("responded-date");
        var respondedBy = $(this).data("responded-by");

        var content = "<strong>Response:</strong><br>" + response + "<br><br>";
        content += "<strong>Responded on:</strong> " + respondedDate + "<br>";
        content += "<strong>Responded by:</strong> " + respondedBy;

        $("#response-content").html(content);
        $("#b2b-view-response-modal").show();
    });

    $(".b2b-close-btn").on("click", function(){
        var index = $(this).data("index");
        $("#inquiry_index").val(index);
        $("#inquiry_status").val("closed");
        $("input[name=admin_response]").val("Inquiry closed by admin.");
        $("form").submit();
    });

    $(".b2b-delete-btn").on("click", function(){
        var index = $(this).data("index");
        $("#delete_inquiry_index").val(index);
        $("#b2b-delete-modal").show();
    });

    // Modal Close Functions
    $(".b2b-modal-close").on("click", function(){
        $(".b2b-modal").hide();
    });

    $(window).on("click", function(e){
        if($(e.target).hasClass("b2b-modal")){
            $(".b2b-modal").hide();
        }
    });

    // Form Validation Enhancements
    $('.b2b-admin-form').on('submit', function(e) {
        var form = $(this);
        var requiredFields = form.find('[required]');
        var isValid = true;
        
        requiredFields.each(function() {
            var field = $(this);
            if (!field.val().trim()) {
                field.addClass('error');
                isValid = false;
            } else {
                field.removeClass('error');
            }
        });
        
        if (!isValid) {
            e.preventDefault();
            alert('Please fill in all required fields.');
        }
    });

    // Real-time Form Validation
    $('.b2b-admin-form input[required], .b2b-admin-form select[required], .b2b-admin-form textarea[required]').on('blur', function() {
        var field = $(this);
        if (!field.val().trim()) {
            field.addClass('error');
        } else {
            field.removeClass('error');
        }
    });

    // Email Validation
    $('.b2b-admin-form input[type="email"]').on('blur', function() {
        var field = $(this);
        var email = field.val().trim();
        var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        
        if (email && !emailRegex.test(email)) {
            field.addClass('error');
        } else {
            field.removeClass('error');
        }
    });

    // Number Validation
    $('.b2b-admin-form input[type="number"]').on('blur', function() {
        var field = $(this);
        var value = parseFloat(field.val());
        var min = parseFloat(field.attr('min'));
        var max = parseFloat(field.attr('max'));
        
        if (field.val() && (isNaN(value) || (min && value < min) || (max && value > max))) {
            field.addClass('error');
        } else {
            field.removeClass('error');
        }
    });

    // Toggle Switch Enhancement
    $('.b2b-admin-toggle input').on('change', function() {
        var toggle = $(this).closest('.b2b-admin-toggle');
        var isChecked = $(this).is(':checked');
        
        if (isChecked) {
            toggle.addClass('active');
        } else {
            toggle.removeClass('active');
        }
    });

    // Table Row Actions
    $('.b2b-admin-table tbody tr').on('click', function(e) {
        if (!$(e.target).is('button, a, input, select')) {
            $(this).toggleClass('selected');
        }
    });

    // Bulk Actions
    $('#select-all-users').on('change', function() {
        var isChecked = $(this).is(':checked');
        $('.user-checkbox').prop('checked', isChecked);
    });

    $('.user-checkbox').on('change', function() {
        var totalCheckboxes = $('.user-checkbox').length;
        var checkedCheckboxes = $('.user-checkbox:checked').length;
        
        if (checkedCheckboxes === totalCheckboxes) {
            $('#select-all-users').prop('checked', true);
        } else {
            $('#select-all-users').prop('checked', false);
        }
    });

    // Auto-save Form Data
    $('.b2b-admin-form input, .b2b-admin-form select, .b2b-admin-form textarea').on('change', function() {
        var form = $(this).closest('form');
        var formId = form.attr('id') || 'b2b-form';
        var formData = form.serialize();
        
        // Save to localStorage
        localStorage.setItem('b2b_' + formId, formData);
    });

    // Restore Form Data on Page Load
    $('.b2b-admin-form').each(function() {
        var form = $(this);
        var formId = form.attr('id') || 'b2b-form';
        var savedData = localStorage.getItem('b2b_' + formId);
        
        if (savedData) {
            var params = new URLSearchParams(savedData);
            params.forEach(function(value, key) {
                var field = form.find('[name="' + key + '"]');
                if (field.length) {
                    if (field.is(':checkbox, :radio')) {
                        field.filter('[value="' + value + '"]').prop('checked', true);
                    } else {
                        field.val(value);
                    }
                }
            });
        }
    });

    // Clear Form Data on Successful Submit
    $('.b2b-admin-form').on('submit', function() {
        var form = $(this);
        var formId = form.attr('id') || 'b2b-form';
        
        // Clear localStorage after successful submit
        setTimeout(function() {
            localStorage.removeItem('b2b_' + formId);
        }, 1000);
    });

    // Enhanced Button States
    $('.b2b-admin-btn').on('click', function() {
        var button = $(this);
        var originalText = button.text();
        
        if (!button.hasClass('processing')) {
            button.addClass('processing').text('Processing...');
            
            // Auto-restore after 5 seconds
            setTimeout(function() {
                button.removeClass('processing').text(originalText);
            }, 5000);
        }
    });

    // Tooltip Enhancement
    $('[data-tooltip]').each(function() {
        var element = $(this);
        var tooltip = element.attr('data-tooltip');
        
        element.on('mouseenter', function() {
            var tooltipDiv = $('<div class="b2b-tooltip">' + tooltip + '</div>');
            $('body').append(tooltipDiv);
            
            var offset = element.offset();
            tooltipDiv.css({
                position: 'absolute',
                top: offset.top - tooltipDiv.outerHeight() - 5,
                left: offset.left + (element.outerWidth() / 2) - (tooltipDiv.outerWidth() / 2),
                background: '#333',
                color: '#fff',
                padding: '5px 10px',
                borderRadius: '4px',
                fontSize: '12px',
                zIndex: 9999
            });
        });
        
        element.on('mouseleave', function() {
            $('.b2b-tooltip').remove();
        });
    });

    // Responsive Table Enhancement
    function makeTableResponsive() {
        $('.b2b-admin-table').each(function() {
            var table = $(this);
            if (table.hasClass('responsive')) return;
            
            table.addClass('responsive');
            table.wrap('<div class="table-responsive"></div>');
        });
    }

    // Initialize responsive tables
    makeTableResponsive();

    // Window resize handler
    $(window).on('resize', function() {
        makeTableResponsive();
    });

    // Success/Error Message Auto-hide
    $('.notice').each(function() {
        var notice = $(this);
        if (notice.hasClass('is-dismissible')) {
            setTimeout(function() {
                notice.fadeOut();
            }, 5000);
        }
    });

    // Initialize all enhancements
    console.log('B2B Commerce Admin JavaScript loaded successfully');
});
