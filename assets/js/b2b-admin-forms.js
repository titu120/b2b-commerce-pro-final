jQuery(document).ready(function($) {
    // Debug: Log form submission attempts
    $('#b2b-add-user-form').on('submit', function(e) {
        console.log('Form submission detected');
        console.log('Form data:', $(this).serialize());
        
        // Check if all required fields are filled
        var username = $('#username').val();
        var email = $('#email').val();
        var password = $('#password').val();
        var role = $('#role').val();
        
        console.log('Username:', username);
        console.log('Email:', email);
        console.log('Password:', password);
        console.log('Role:', role);
        
        if (!username || !email || !password || !role) {
            console.log('Missing required fields');
            alert('Please fill in all required fields');
            e.preventDefault();
            return false;
        }
        
        console.log('Form submission proceeding...');
    });
    
    // Clear form after successful submission
    if ($('.b2b-admin-card[style*="color: #2196f3"]').length > 0) {
        setTimeout(function() {
            $('#b2b-add-user-form')[0].reset();
            $('#username').val('');
            $('#email').val('');
            $('#password').val('');
            $('#role').val('');
            $('#company').val('');
        }, 100);
    }
    
    // Prevent auto-fill on page load
    $('#username, #email, #password, #company').on('focus', function() {
        if ($(this).val() === 'admin' || $(this).val() === '.....') {
            $(this).val('');
        }
    });
    
    // Only clear form on page load if there are no success/error messages
    if ($('.b2b-admin-card[style*="color: #2196f3"], .b2b-admin-card[style*="color: #dc3545"]').length === 0) {
        $('#b2b-add-user-form')[0].reset();
    }
});
