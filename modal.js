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

    var postModalRequestToken = 0;

    function getSafeFieldValue(value) {
        if (value === null) {
            return '';
        }

        if (typeof value === 'boolean') {
            return value ? '1' : '0';
        }

        if (typeof value === 'string' || (typeof value === 'number' && isFinite(value))) {
            return value;
        }

        return null;
    }

    function hasOwnProperty(object, property) {
        return Object.prototype.hasOwnProperty.call(object, property);
    }

    function isValidCalendarDate(year, month, day) {
        var date = new Date(Date.UTC(year, month - 1, day));
        return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
    }

    function normalizeDateForInput(value, returnFormat) {
        if (value === null || value === '' || value === false) {
            return '';
        }

        if (typeof value !== 'string' && typeof value !== 'number') {
            return null;
        }

        var stringValue = String(value);
        var parts;

        if ('Ymd' === returnFormat && /^[0-9]{8}$/.test(stringValue)) {
            parts = [Number(stringValue.slice(0, 4)), Number(stringValue.slice(4, 6)), Number(stringValue.slice(6, 8))];
        } else if ('Y-m-d' === returnFormat && /^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(stringValue)) {
            parts = [Number(stringValue.slice(0, 4)), Number(stringValue.slice(5, 7)), Number(stringValue.slice(8, 10))];
        } else if ('d/m/Y' === returnFormat && /^[0-9]{2}\/[0-9]{2}\/[0-9]{4}$/.test(stringValue)) {
            parts = [Number(stringValue.slice(6, 10)), Number(stringValue.slice(3, 5)), Number(stringValue.slice(0, 2))];
        } else if ('m/d/Y' === returnFormat && /^[0-9]{2}\/[0-9]{2}\/[0-9]{4}$/.test(stringValue)) {
            parts = [Number(stringValue.slice(6, 10)), Number(stringValue.slice(0, 2)), Number(stringValue.slice(3, 5))];
        } else {
            return null;
        }

        return isValidCalendarDate(parts[0], parts[1], parts[2]) ? parts[0].toString().padStart(4, '0') + '-' + parts[1].toString().padStart(2, '0') + '-' + parts[2].toString().padStart(2, '0') : null;
    }

    function resetPostModalFields() {
        var modal = $('#editPostModal');

        modal.find('#edit_post_id, #edit_post_title, #edit_post_content').val('');
        modal.find('#edit_post_category').empty();
        modal.find('.edit_acf_fields').hide().find('input, select, textarea').val('').prop('disabled', false);
        modal.find('#edit_acf_unavailable_notice').hide().text('');
        modal.find('#edit_featured_image').val('');
    }

    function closePostModal() {
        postModalRequestToken += 1;
        $('#editPostModal').hide();
    }

    function resetPostFormState() {
        var form = $('#edit-post-form');
        var submitControl = form.find('input[type="submit"][name="submit_edit"], button[type="submit"][name="submit_edit"]').first();

        form.removeData('fpm-submit-pending');
        form.find('[data-fpm-submit-value="true"]').remove();
        submitControl.prop('disabled', false).removeAttr('aria-disabled');
    }

    $('#edit-post-form').on('submit', function(e) {
        var form = $(this);
        var submitControl = form.find('input[type="submit"][name="submit_edit"], button[type="submit"][name="submit_edit"]').first();

        if (form.data('fpm-submit-pending')) {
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
            'data-fpm-submit-value': 'true'
        }).appendTo(form);
        form.data('fpm-submit-pending', true);
        submitControl.prop('disabled', true).attr('aria-disabled', 'true');
    });

    $(window).on('pageshow', function() {
        resetPostFormState();
    });

    $('.edit-post-link').click(function(e) {
        e.preventDefault();
        var editLink = $(this);

        if (editLink.data('fpm-request-pending')) {
            return;
        }

        var postId = $(this).data('post-id');
        var modal = $('#editPostModal');
        var requestToken = ++postModalRequestToken;

        resetPostModalFields();
        modal.hide();
        editLink.data('fpm-request-pending', true).addClass('is-loading').attr('aria-disabled', 'true');

        $.ajax({
            url: fpm_post_management.ajaxurl,
            type: 'POST',
            timeout: ajaxTimeout,
            data: {
                action: 'get_post_data',
                post_id: postId,
                nonce: fpm_post_management.get_post_nonce
            },
            success: function(response) {
                if (requestToken !== postModalRequestToken) {
                    return;
                }

                if (isValidResponse(response) && response.success === true && response.data !== null && typeof response.data === 'object') {
                    var postData = response.data;
                    var categories = Array.isArray(postData.categories) ? postData.categories : [];
                    var acfFields = postData.acf_fields !== null && typeof postData.acf_fields === 'object' ? postData.acf_fields : {};
                    var acfFieldTypes = postData.acf_field_types !== null && typeof postData.acf_field_types === 'object' ? postData.acf_field_types : {};
                    var acfDateReturnFormats = postData.acf_date_return_formats !== null && typeof postData.acf_date_return_formats === 'object' ? postData.acf_date_return_formats : {};
                    var acfAvailable = postData.acf_available !== false;
                    var postId = Number(postData.post_id);
                    var postCategory = (typeof postData.post_category === 'number' || typeof postData.post_category === 'string') && Number(postData.post_category) > 0 ? postData.post_category : '';

                    if ((typeof postData.post_id !== 'number' && typeof postData.post_id !== 'string') || !isFinite(postId) || postId <= 0 || -1 === $.inArray(postData.post_type, ['post', 'jobs', 'events'])) {
                        showRequestError(response, 'The post data was incomplete. Please try again.');
                        return;
                    }

                    modal.find('#edit_post_id').val(postData.post_id);
                    modal.find('#edit_post_title').val(getSafeFieldValue(postData.post_title));
                    modal.find('#edit_post_content').val(getSafeFieldValue(postData.post_content));

                    // Populate categories
                    var categorySelect = modal.find('#edit_post_category');
                    categorySelect.empty();
                    categories.forEach(function(category) {
                        if (category === null || typeof category !== 'object' || (typeof category.term_id !== 'number' && typeof category.term_id !== 'string') || !isFinite(Number(category.term_id)) || Number(category.term_id) <= 0 || typeof category.name !== 'string') {
                            return;
                        }

                        var option = $('<option></option>').attr('value', category.term_id).text(category.name);
                        if (category.term_id == postData.post_category) {
                            option.attr('selected', 'selected');
                        }
                        categorySelect.append(option);
                    });
                    categorySelect.val(postCategory);

                    // Hide all ACF fields initially
                    modal.find('.edit_acf_fields').hide();

                    var acfNotice = modal.find('#edit_acf_unavailable_notice');
                    acfNotice.hide().text('');

                    // Show relevant ACF fields based on post type
                    if (postData.post_type == 'events') {
                        var eventFields = ['time_of_event', 'date_of_event', 'event_access', 'link'];
                        var unavailableEventFields = !acfAvailable;
                        eventFields.forEach(function(fieldName) {
                            var field = modal.find('#edit_' + fieldName);
                            if (!acfAvailable || !hasOwnProperty(acfFields, fieldName)) {
                                field.val('').prop('disabled', true);
                                unavailableEventFields = true;
                                return;
                            }

                            var eventFieldValue = getSafeFieldValue(acfFields[fieldName]);
                            if (eventFieldValue === null) {
                                field.val('').prop('disabled', true);
                                unavailableEventFields = true;
                                return;
                            }

                            field.val(eventFieldValue).prop('disabled', false);
                        });

                        if (acfAvailable && hasOwnProperty(acfFields, 'date_of_event') && acfFieldTypes.date_of_event === 'date_picker' && typeof acfDateReturnFormats.date_of_event === 'string') {
                            var eventDate = normalizeDateForInput(acfFields.date_of_event, acfDateReturnFormats.date_of_event);
                            var eventDateField = modal.find('#edit_date_of_event');
                            if (eventDate === null) {
                                eventDateField.val('').prop('disabled', true);
                                unavailableEventFields = true;
                            } else {
                                eventDateField.val(eventDate).prop('disabled', false);
                            }
                        } else if (acfAvailable) {
                            modal.find('#edit_date_of_event').val('').prop('disabled', true);
                            unavailableEventFields = true;
                        }

                        modal.find('#edit_acf_fields_events').show();
                        if (unavailableEventFields) {
                            acfNotice.text(acfAvailable ? 'Some event fields are unavailable and will be preserved.' : 'Event fields are unavailable because Advanced Custom Fields is inactive. Existing values will be preserved.').show();
                        }
                    } else if (postData.post_type == 'jobs') {
                        var jobFields = ['location', 'duration', 'rate_range', 'how_to_apply'];
                        var unavailableJobFields = !acfAvailable;
                        jobFields.forEach(function(fieldName) {
                            var field = modal.find('#edit_' + fieldName);
                            if (!acfAvailable || !hasOwnProperty(acfFields, fieldName)) {
                                field.val('').prop('disabled', true);
                                unavailableJobFields = true;
                                return;
                            }

                            var jobFieldValue = getSafeFieldValue(acfFields[fieldName]);
                            if (jobFieldValue === null) {
                                field.val('').prop('disabled', true);
                                unavailableJobFields = true;
                                return;
                            }

                            field.val(jobFieldValue).prop('disabled', false);
                        });

                        modal.find('#edit_acf_fields_jobs').show();
                        if (unavailableJobFields) {
                            acfNotice.text(acfAvailable ? 'Some job fields are unavailable and will be preserved.' : 'Job fields are unavailable because Advanced Custom Fields is inactive. Existing values will be preserved.').show();
                        }
                    }

                    modal.show();
                } else {
                    showRequestError(response, 'The post could not be loaded. Please try again.');
                }
            },
            error: function(xhr, textStatus) {
                showRequestError(null, 'The post could not be loaded. Please try again.', textStatus);
            },
            complete: function() {
                editLink.removeData('fpm-request-pending').removeClass('is-loading').removeAttr('aria-disabled');
            }
        });
    });

    $('.delete-post-link').click(function(e) {
        e.preventDefault();
        if (confirm('Are you sure you want to delete this post?')) {
            var deleteLink = $(this);
            if (deleteLink.data('fpm-request-pending')) {
                return;
            }

            var postId = deleteLink.data('post-id');
            var postItem = $(this).closest('tr');
            deleteLink.data('fpm-request-pending', true).addClass('is-loading').attr('aria-disabled', 'true');

            $.ajax({
                url: fpm_post_management.ajaxurl,
                type: 'POST',
                timeout: ajaxTimeout,
                data: {
                    action: 'delete_post',
                    post_id: postId,
                    nonce: fpm_post_management.delete_post_nonce
                },
                success: function(response) {
                    if (isValidResponse(response) && response.success === true && typeof response.data === 'string' && response.data.trim() !== '') {
                        postItem.remove();
                    } else {
                        showRequestError(response, isValidResponse(response) && response.success === false ? 'Failed to delete the post.' : 'The post deletion could not be confirmed. Check the current data before trying again.', null, true);
                    }
                },
                error: function(xhr, textStatus) {
                    showRequestError(null, 'The post deletion could not be confirmed. Check the current data before trying again.', textStatus, true);
                },
                complete: function() {
                    deleteLink.removeData('fpm-request-pending').removeClass('is-loading').removeAttr('aria-disabled');
                }
            });
        }
    });

    $('#editPostModal .close').click(function() {
        closePostModal();
    });

    $('#editPostModal').click(function(event) {
        if (event.target === this) {
            closePostModal();
        }
    });
});
