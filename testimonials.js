jQuery(document).ready(function($) {

    var ajaxTimeout = 15000;

    function isValidResponse(response) {
        return response !== null && typeof response === 'object' && typeof response.success === 'boolean';
    }

    function getResponseMessage(response, fallbackMessage) {
        if (isValidResponse(response) && typeof response.data === 'string' && response.data.trim() !== '') {
            return response.data;
        }

        return fallbackMessage;
    }

    function showRequestError(response, fallbackMessage, textStatus, outcomeUnknown) {
        if ('timeout' === textStatus) {
            alert(outcomeUnknown ? 'The request timed out. The operation may have completed. Check the current data before trying again.' : 'The request timed out. Please try again.');
            return;
        }

        alert(getResponseMessage(response, fallbackMessage));
    }

    var testimonialModalRequestToken = 0;

    function getSafeFieldValue(value) {
        if (typeof value === 'string' || (typeof value === 'number' && isFinite(value))) {
            return value;
        }

        return '';
    }

    function resetTestimonialModalFields() {
        var modal = $('#edit-testimonial-modal');

        modal.find('#tp_testimonial_id, #tp_edit_name, #tp_edit_designation, #tp_edit_message').val('');
    }

    function closeTestimonialModal() {
        testimonialModalRequestToken += 1;
        $('#edit-testimonial-modal').hide();
    }

    function resetTestimonialFormState() {
        var form = $('#testimonial-form');
        var submitControl = form.find('input[type="submit"][name="tp_submit"], button[type="submit"][name="tp_submit"]').first();

        form.removeData('tp-submit-pending');
        form.find('[data-tp-submit-value="true"]').remove();
        submitControl.prop('disabled', false).removeAttr('aria-disabled');
    }

    $('#testimonial-form').on('submit', function(e) {
        var form = $(this);
        var submitControl = form.find('input[type="submit"][name="tp_submit"], button[type="submit"][name="tp_submit"]').first();

        if (form.data('tp-submit-pending')) {
            e.preventDefault();
            return;
        }

        if (this.checkValidity && !this.checkValidity()) {
            return;
        }

        if (!submitControl.length) {
            return;
        }

        $('<input>', {
            type: 'hidden',
            name: submitControl.attr('name'),
            value: submitControl.val(),
            'data-tp-submit-value': 'true'
        }).appendTo(form);
        form.data('tp-submit-pending', true);
        submitControl.prop('disabled', true).attr('aria-disabled', 'true');
    });

    $(window).on('pageshow', function() {
        resetTestimonialFormState();
    });

    // Show modal and populate form with testimonial data
    $('.edit-testimonial').on('click', function(e) {
        e.preventDefault();
        var editLink = $(this);
        if (editLink.data('tp-request-pending')) {
            return;
        }

        var id = editLink.data('id');
        var modal = $('#edit-testimonial-modal');
        var requestToken = ++testimonialModalRequestToken;

        resetTestimonialModalFields();
        modal.hide();
        editLink.data('tp-request-pending', true).addClass('is-loading').attr('aria-disabled', 'true');
        
        // Send AJAX request to fetch testimonial data
        $.ajax({
            url: tp_testimonials_obj.ajaxurl,
            type: 'POST',
            timeout: ajaxTimeout,
            data: {
                action: 'tp_get_testimonial',
                testimonial_id: id,
                nonce: tp_testimonials_obj.get_nonce
            },
            success: function(response) {
            if (requestToken !== testimonialModalRequestToken) {
                return;
            }

            if (isValidResponse(response) && response.success === true && response.data !== null && typeof response.data === 'object' && !Array.isArray(response.data)) {
                var testimonial = response.data;

                if (typeof testimonial.id === 'undefined' || typeof testimonial.name !== 'string' || typeof testimonial.designation !== 'string' || typeof testimonial.message !== 'string') {
                    showRequestError(response, 'The testimonial data was incomplete. Please try again.');
                    return;
                }

                modal.find('#tp_testimonial_id').val(getSafeFieldValue(testimonial.id));
                modal.find('#tp_edit_name').val(getSafeFieldValue(testimonial.name));
                modal.find('#tp_edit_designation').val(getSafeFieldValue(testimonial.designation));
                modal.find('#tp_edit_message').val(getSafeFieldValue(testimonial.message));

                modal.show();
            } else {
                showRequestError(response, 'The testimonial could not be loaded. Please try again.');
            }
            },
            error: function(xhr, textStatus) {
                showRequestError(null, 'The testimonial could not be loaded. Please try again.', textStatus);
            },
            complete: function() {
                editLink.removeData('tp-request-pending').removeClass('is-loading').removeAttr('aria-disabled');
            }
        });
    });

    // Close modal
    $('#edit-testimonial-modal .close').on('click', function() {
        closeTestimonialModal();
    });

    $('#edit-testimonial-modal').on('click', function(event) {
        if (event.target === this) {
            closeTestimonialModal();
        }
    });

    // Handle form submission
    $('#edit-testimonial-modal #edit-testimonial-form').on('submit', function(e) {
        e.preventDefault();
        var form = $(this);
        var submitButton = form.find('input[type="submit"], button[type="submit"]').first();
        if (form.data('tp-request-pending')) {
            return;
        }

        form.data('tp-request-pending', true);
        submitButton.prop('disabled', true).attr('aria-disabled', 'true');
        let uid = form.find('#tp_testimonial_id').val();
        let uname = form.find('#tp_edit_name').val();
        let udesign = form.find('#tp_edit_designation').val();
        let umsg = form.find('#tp_edit_message').val();

        $.ajax({
            url: tp_testimonials_obj.ajaxurl,
            type: 'POST',
            timeout: ajaxTimeout,
            data: {action: 'tp_handle_testimonial_update',tp_testimonial_id: uid, tp_edit_name: uname, tp_edit_designation: udesign,tp_edit_message:umsg,nonce: tp_testimonials_obj.update_nonce},
            success: function(response) {
            if (isValidResponse(response) && response.success === true && typeof response.data === 'string' && response.data.trim() !== '') {
                alert('Testimonial updated successfully');
                location.reload(); // or update UI accordingly
            } else {
                showRequestError(response, isValidResponse(response) && response.success === false ? 'The testimonial could not be updated. Please try again.' : 'The testimonial update could not be confirmed. Check the current data before trying again.', null, true);
            }
            },
            error: function(xhr, textStatus) {
                showRequestError(null, 'The testimonial update could not be confirmed. Check the current data before trying again.', textStatus, true);
            },
            complete: function() {
                form.removeData('tp-request-pending');
                submitButton.prop('disabled', false).removeAttr('aria-disabled');
            }
        });
    });


    


    $('.delete-testimonial').on('click', function(e) {
        e.preventDefault();
        if (confirm('Are you sure you want to delete this testimonial?')) {
            var deleteLink = $(this);
            if (deleteLink.data('tp-request-pending')) {
                return;
            }

            var id = deleteLink.data('id');
            deleteLink.data('tp-request-pending', true).addClass('is-loading').attr('aria-disabled', 'true');
            $.ajax({
                url: tp_testimonials_obj.ajaxurl,
                type: 'POST',
                timeout: ajaxTimeout,
                data: {
                    action: 'tp_delete_testimonial',
                    id: id,
                    nonce: tp_testimonials_obj.delete_nonce
                },
                success: function(response) {
                    if (isValidResponse(response) && response.success === true && typeof response.data === 'string' && response.data.trim() !== '') {
                        location.reload();
                        return;
                    }

                    showRequestError(response, isValidResponse(response) && response.success === false ? 'Failed to delete the testimonial.' : 'The testimonial deletion could not be confirmed. Check the current data before trying again.', null, true);
                },
                error: function(xhr, textStatus) {
                    showRequestError(null, 'The testimonial deletion could not be confirmed. Check the current data before trying again.', textStatus, true);
                },
                complete: function() {
                    deleteLink.removeData('tp-request-pending').removeClass('is-loading').removeAttr('aria-disabled');
                }
            });
        }
    });

    $('.testimonial-item').on('click', '.show-more', function(e) {
        e.preventDefault();
        var $this = $(this);
        $this.prev('.full-text').toggle();
        $this.prev().prev('.short-text').toggle();
        $this.text($this.text() === 'Show more' ? 'Show less' : 'Show more');
    });
});
