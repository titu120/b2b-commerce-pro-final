/**
 * B2B Commerce Admin Panel JavaScript Functions
 * Handles admin panel interactions and AJAX requests
 */

// Wait for DOM to be ready
document.addEventListener('DOMContentLoaded', function() {
    // Handle respond button clicks
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('b2b-respond-btn')) {
            e.preventDefault();
            const index = e.target.getAttribute('data-index');
            showRespondModal(index);
        }
        
        if (e.target.classList.contains('b2b-close-btn')) {
            e.preventDefault();
            const index = e.target.getAttribute('data-index');
            closeInquiry(index);
        }
        
        if (e.target.classList.contains('b2b-delete-btn')) {
            e.preventDefault();
            const index = e.target.getAttribute('data-index');
            deleteInquiry(index);
        }
    });
});

// Flag to prevent multiple executions
let isResponding = false;

// Show respond modal - SIMPLE VERSION
function showRespondModal(index) {
    // Prevent multiple executions
    if (isResponding) {
        return;
    }
    
    isResponding = true;
    
    // Simple prompt-based response
    const response = prompt('Enter your response to the customer:');
    
    if (response && response.trim() !== '') {
        // Send the response immediately
        sendResponseAjax(index, response.trim());
    } else {
        // Reset flag if user cancelled
        isResponding = false;
    }
}

// Submit response
function submitResponse(index) {
    // Get the modal first
    const modal = document.querySelector('.b2b-modal');
    if (!modal) {
        alert('Error: Modal not found.');
        return;
    }
    
    // Try multiple ways to find the textarea
    let responseTextarea = modal.querySelector('#admin-response');
    
    if (!responseTextarea) {
        // Try finding by name attribute
        responseTextarea = modal.querySelector('textarea[name="admin-response"]');
    }
    
    if (!responseTextarea) {
        // Try finding any textarea in the modal
        responseTextarea = modal.querySelector('textarea');
    }
    
    if (!responseTextarea) {
        alert('Error: Response textarea not found. Please try again.');
        return;
    }
    
    // Get the response text - try multiple methods
    let response = responseTextarea.value;
    
    // If value is empty, try getting it differently
    if (!response) {
        response = responseTextarea.textContent || responseTextarea.innerText || '';
    }
    
    // Debug information
    console.log('=== DEBUG INFO ===');
    console.log('Modal found:', !!modal);
    console.log('Textarea found:', !!responseTextarea);
    console.log('Textarea element:', responseTextarea);
    console.log('Raw value:', response);
    console.log('Trimmed value:', response.trim());
    console.log('Length:', response.length);
    console.log('Textarea HTML:', responseTextarea.outerHTML);
    console.log('==================');
    
    // Check if response is empty
    if (!response || response.trim() === '') {
        // Try one more time to get the value
        const finalValue = responseTextarea.value || responseTextarea.textContent || responseTextarea.innerText || '';
        console.log('Final attempt - value:', finalValue);
        
        if (!finalValue || finalValue.trim() === '') {
            alert('Please enter a response before sending. Current value: "' + response + '"');
            responseTextarea.focus();
            return;
        } else {
            // Use the final value
            response = finalValue;
        }
    }
    
    // Continue with the AJAX request
    sendResponseAjax(index, response);
}

// Simple AJAX request function
function sendResponseAjax(index, response) {
    // Remove the loading alert to prevent multiple alerts
    console.log('Sending response...');
    
    // Make AJAX request
    fetch(ajaxurl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=b2b_update_inquiry_ajax&inquiry_index=${index}&status=responded&admin_response=${encodeURIComponent(response)}&nonce=${b2b_admin.update_inquiry_nonce}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Response sent successfully!');
            location.reload(); // Refresh to show updated status
        } else {
            alert('Error: ' + (data.data || 'Failed to send response'));
        }
    })
    .catch(error => {
        alert('Error: ' + error.message);
    })
    .finally(() => {
        // Reset flag after request completes
        isResponding = false;
    });
}

// Close inquiry
function closeInquiry(index) {
    if (!confirm('Are you sure you want to close this inquiry?')) {
        return;
    }
    
    fetch(ajaxurl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=b2b_update_inquiry_ajax&inquiry_index=${index}&status=closed&nonce=${b2b_admin.update_inquiry_nonce}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Error: ' + (data.data || 'Failed to close inquiry'));
        }
    });
}

// Delete inquiry
function deleteInquiry(index) {
    if (!confirm('Are you sure you want to delete this inquiry? This action cannot be undone.')) {
        return;
    }
    
    fetch(ajaxurl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=b2b_delete_inquiry_ajax&inquiry_index=${index}&nonce=${b2b_admin.delete_inquiry_nonce}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Error: ' + (data.data || 'Failed to delete inquiry'));
        }
    });
}

// Decline quote
function declineQuote(index) {
    if (!confirm('Are you sure you want to decline this quote?')) {
        return;
    }
    
    fetch(ajaxurl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=b2b_update_quote_ajax&quote_index=${index}&status=declined&nonce=${b2b_admin.update_quote_nonce}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Quote declined successfully!');
            location.reload();
        } else {
            alert('Error: ' + (data.data || 'Failed to decline quote'));
        }
    });
}

// Approve quote
function approveQuote(index) {
    if (!confirm('Are you sure you want to approve this quote?')) {
        return;
    }
    
    fetch(ajaxurl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=b2b_update_quote_ajax&quote_index=${index}&status=approved&nonce=${b2b_admin.update_quote_nonce}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Quote approved successfully!');
            location.reload();
        } else {
            alert('Error: ' + (data.data || 'Failed to approve quote'));
        }
    });
}

// Delete quote
function deleteQuote(index) {
    if (!confirm('Are you sure you want to delete this quote? This action cannot be undone.')) {
        return;
    }
    
    fetch(ajaxurl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `action=b2b_delete_quote_ajax&quote_index=${index}&nonce=${b2b_admin.delete_quote_nonce}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Quote deleted successfully!');
            location.reload();
        } else {
            alert('Error: ' + (data.data || 'Failed to delete quote'));
        }
    });
}

// Close modal
function closeModal() {
    const modal = document.querySelector('.b2b-modal');
    if (modal) {
        modal.remove();
    }
}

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
