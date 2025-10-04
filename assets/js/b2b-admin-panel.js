/**
 * B2B Commerce Admin Panel JavaScript Functions
 * Handles admin panel interactions and AJAX requests
 */

// Delete user function
function b2bDeleteUser(userId, nonce) {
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
}

// Export B2B data function
function exportB2BData(type) {
    jQuery.post(ajaxurl, {
        action: 'b2b_export_data',
        type: type,
        nonce: b2b_admin_ajax.nonce
    }, function(response) {
        if (response.success) {
            // Create and download CSV file
            var blob = new Blob([response.data], {type: 'text/csv'});
            var url = window.URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'b2b_' + type + '_' + new Date().toISOString().slice(0,10) + '.csv';
            a.click();
        } else {
            alert('Export failed: ' + response.data);
        }
    });
}

// Handle dismissible notifications
jQuery(document).ready(function($) {
    $(".notice[data-notification]").on("click", ".notice-dismiss", function() {
        var notification = $(this).closest(".notice").data("notification");
        $.post(ajaxurl, {
            action: "b2b_dismiss_notification",
            notification: notification,
            nonce: b2b_admin_ajax.nonce
        });
    });
});
