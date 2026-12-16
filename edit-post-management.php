<?php

if (!defined('ABSPATH')) {
	exit;
}
// Display the user posts list with edit links
function display_user_posts() {
    if (is_user_logged_in()) {
        $current_user = wp_get_current_user();
        $args = [
            'author' => $current_user->ID,
            'post_status' => ['publish', 'pending', 'draft'],
            'post_type' => ['jobs', 'events', 'post'],
            'posts_per_page' => -1,
        ];
        $user_posts = new WP_Query($args);

        if ($user_posts->have_posts()) {
            echo '<table class="user-posts-table">';
            echo '<thead>';
            echo '<tr>';
            echo '<th>Title</th>';
            echo '<th>Status</th>';
            echo '<th>Actions</th>';
            echo '</tr>';
            echo '</thead>';
            echo '<tbody>';
            while ($user_posts->have_posts()) {
                $user_posts->the_post();
                $post_status = get_post_status();
                $status_text = ($post_status === 'publish') ? 'Published' : ucfirst($post_status);
                echo '<tr class="user-post-item">';
	                echo '<td><a href="' . esc_url(get_permalink()) . '">' . esc_html(get_the_title()) . '</a></td>';
	                echo '<td>' . esc_html($status_text) . '</td>';
                echo '<td>';
	                echo '<a href="#" class="edit-post-link" data-post-id="' . esc_attr(get_the_ID()) . '">Edit</a> | ';
	                echo '<a href="#" class="delete-post-link" data-post-id="' . esc_attr(get_the_ID()) . '">Delete</a>';
                echo '</td>';
                echo '</tr>';
            }
            echo '</tbody>';
            echo '</table>';
        } else {
            echo '<p>You have no posts.</p>';
        }
        wp_reset_postdata();
    } else {
        echo '<p>You need to be logged in to view your posts.</p>';
    }
}
add_shortcode('user_posts', 'display_user_posts');

// Add the modal form HTML
function add_modal_form() {
    ?>
    <div id="editPostModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <form id="edit-post-form" method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('fpm_edit_post', 'fpm_edit_post_nonce'); ?>
                <input type="hidden" id="edit_post_id" name="edit_post_id" />
                <label for="edit_post_title">Post Title</label>
                <input type="text" id="edit_post_title" name="post_title" required />

                <label for="edit_post_content">Post Content</label>
                <textarea id="edit_post_content" name="post_content" required></textarea>

                <label for="edit_post_category">Post Category</label>
                <select id="edit_post_category" name="post_category">
                <?php
                    $categories = get_categories();
                    foreach ($categories as $category) {
                        echo '<option value="' . esc_attr($category->term_id) . '">' . esc_html($category->name) . '</option>';
                    }
                ?>
                </select>

                <label for="edit_featured_image">Featured Image</label>
                <input type="file" id="edit_featured_image" name="featured_image" />

                <p id="edit_acf_unavailable_notice" class="acf-unavailable-notice" role="status" hidden></p>

   <!-- ACF Fields for Events -->
   <div id="edit_acf_fields_events" class="edit_acf_fields">
                    <label for="edit_time_of_event">Time Of Event</label>
                    <input type="text" id="edit_time_of_event" name="time_of_event"  />

                    <label for="edit_date_of_event">Date Of Event</label>
                    <input type="date" id="edit_date_of_event" name="date_of_event" value="<?php //$date_string = get_field( 'date' ); $date = DateTime::createFromFormat( 'Ymd', $date_string ); echo $date->format( 'j M Y' ); ?>"/>

                    <label for="edit_event_access">Event Access</label>
                    <select id="edit_event_access" name="event_access">
                        <option value="">Select an option</option>
                        <option value="free_to_members">Free To Members</option>
                        <option value="paid">Paid</option>
                        <option value="discounted">Discounted</option>
                        <option value="free_to_all">Free To All</option>
                    </select>

                    <label for="edit_link">URL</label>
                    <input type="url" id="edit_link" name="link" />
                </div>

                <!-- ACF Fields for Jobs -->
                <div id="edit_acf_fields_jobs" class="edit_acf_fields">
                    <label for="edit_location">Location</label>
                    <input type="text" id="edit_location" name="location" />

                    <label for="edit_duration">Duration</label>
                    <input type="text" id="edit_duration" name="duration" />

                    <label for="edit_rate_range">Rate Range</label>
                    <input type="text" id="edit_rate_range" name="rate_range" />

                    <label for="edit_how_to_apply">How To Apply</label>
                    <input type="text" id="edit_how_to_apply" name="how_to_apply" />
                </div>

                <input type="submit" name="submit_edit" value="Update Post" />
            </form>
        </div>
    </div>
    <?php
}
add_action('wp_footer', 'add_modal_form');

/**
 * Remove a file created by the current featured-image upload request.
 *
 * @param string $file_path Absolute path returned by WordPress upload handling.
 * @return void
 */
function fpm_cleanup_featured_image_file($file_path) {
	if (!is_string($file_path) || '' === $file_path || !file_exists($file_path) || !function_exists('wp_delete_file')) {
		return;
	}

	wp_delete_file($file_path);
	if (file_exists($file_path)) {
		error_log('Frontend Post Management: featured-image file cleanup failed.');
	}
}

/**
 * Remove an attachment and files created by the current featured-image request.
 *
 * @param int    $attachment_id   Newly created attachment ID.
 * @param string $original_file   Absolute path returned by upload handling.
 * @param array  $attachment_data Generated metadata, when available.
 * @return void
 */
function fpm_cleanup_featured_image_attachment($attachment_id, $original_file, $attachment_data = array()) {
	$attachment_id = absint($attachment_id);
	if ($attachment_id) {
		wp_delete_attachment($attachment_id, true);
		if (get_post($attachment_id)) {
			error_log('Frontend Post Management: featured-image attachment cleanup failed.');
		}
	}

	if (is_array($attachment_data) && isset($attachment_data['sizes']) && is_array($attachment_data['sizes']) && is_string($original_file)) {
		$directory = dirname($original_file);
		foreach ($attachment_data['sizes'] as $size_data) {
			if (is_array($size_data) && isset($size_data['file']) && is_string($size_data['file'])) {
				fpm_cleanup_featured_image_file(trailingslashit($directory) . basename($size_data['file']));
			}
		}
	}

	fpm_cleanup_featured_image_file($original_file);
}

/**
 * Get verified ACF field definitions without loading field values.
 *
 * @param array $field_names Field names to inspect.
 * @param int   $post_id    Post ID.
 * @return array
 */
function fpm_get_acf_field_definitions($field_names, $post_id) {
	$definitions = array();
	if (!function_exists('get_field_object') || !is_array($field_names)) {
		return $definitions;
	}

	foreach ($field_names as $field_name) {
		$field = get_field_object($field_name, $post_id, false, false);
		if (is_array($field) && isset($field['type']) && is_string($field['type']) && '' !== $field['type']) {
			$definitions[$field_name] = $field;
		}
	}

	return $definitions;
}

/**
 * Compare an ACF value with the value submitted for a known scalar field.
 *
 * @param string $field_type Field type from ACF metadata.
 * @param mixed  $expected   Submitted value.
 * @param mixed  $actual     Persisted raw value.
 * @return bool
 */
function fpm_acf_values_match($field_type, $expected, $actual) {
	if (in_array($field_type, array('true_false'), true)) {
		return (bool) $expected === (bool) $actual;
	}

	if (in_array($field_type, array('number', 'range'), true) && is_numeric($expected) && is_numeric($actual)) {
		return (float) $expected === (float) $actual;
	}

	if (is_scalar($expected) && is_scalar($actual)) {
		return (string) $expected === (string) $actual;
	}

	if ('' === $expected && (null === $actual || false === $actual)) {
		return true;
	}

	return $expected === $actual;
}

/**
 * Update an ACF field and verify the persisted raw value.
 *
 * ACF may return false when the submitted value is unchanged, so persistence
 * is verified instead of treating the return value alone as a failure.
 *
 * @param string $field_name Field name.
 * @param mixed  $value      Sanitized value.
 * @param int    $post_id    Post ID.
 * @param string $field_type Field type from ACF metadata.
 * @return bool
 */
function fpm_update_acf_field_verified($field_name, $value, $post_id, $field_type) {
	$update_result = update_field($field_name, $value, $post_id);
	if (!is_bool($update_result) && !is_int($update_result)) {
		error_log('Frontend Post Management: ACF field update returned an unexpected result.');
		return false;
	}

	$persisted_value = get_field($field_name, $post_id, false);

	if (!fpm_acf_values_match($field_type, $value, $persisted_value)) {
		error_log('Frontend Post Management: ACF field persistence verification failed.');
		return false;
	}

	return true;
}

// Handle the AJAX request to get post data
function get_post_data() {
	if (!check_ajax_referer('fpm_get_post_data', 'nonce', false)) {
		wp_send_json_error('Invalid security token', 403);
	}

	if (!is_user_logged_in()) {
		wp_send_json_error('Authentication required', 401);
	}

	$post_id = fpm_get_positive_int(isset($_POST['post_id']) ? wp_unslash($_POST['post_id']) : '');
	$post = $post_id ? get_post($post_id) : null;
	if (!$post || !in_array($post->post_type, fpm_get_supported_post_types(), true) || !in_array($post->post_status, array('publish', 'pending', 'draft'), true)) {
		wp_send_json_error('Invalid post', 400);
	}

	if ((int) $post->post_author !== get_current_user_id() || !current_user_can('edit_post', $post_id)) {
		wp_send_json_error('Permission denied', 403);
	}

	$post_type = $post->post_type;
	$acf_fields = array();
	$acf_field_types = array();
	$acf_date_return_formats = array();
	$acf_available = function_exists('get_field') && function_exists('update_field') && function_exists('get_field_object');
	if ('events' === $post_type && $acf_available) {
		$field_names = array('time_of_event', 'date_of_event', 'event_access', 'link');
		$definitions = fpm_get_acf_field_definitions($field_names, $post_id);
	} elseif ('jobs' === $post_type && $acf_available) {
		$field_names = array('location', 'duration', 'rate_range', 'how_to_apply');
		$definitions = fpm_get_acf_field_definitions($field_names, $post_id);
	} else {
		$field_names = array();
		$definitions = array();
	}
	foreach ($definitions as $field_name => $definition) {
		$acf_fields[$field_name] = get_field($field_name, $post_id);
		$acf_field_types[$field_name] = $definition['type'];
		if ('date_of_event' === $field_name && isset($definition['return_format']) && is_string($definition['return_format'])) {
			$acf_date_return_formats[$field_name] = $definition['return_format'];
		}
	}

	$taxonomy = fpm_get_post_taxonomy($post_type);
	$terms = $taxonomy && taxonomy_exists($taxonomy) ? wp_get_post_terms($post_id, $taxonomy) : array();
	$post_category = (!empty($terms) && !is_wp_error($terms)) ? (int) $terms[0]->term_id : 0;
	$categories = $taxonomy && taxonomy_exists($taxonomy) ? get_terms(array('taxonomy' => $taxonomy, 'hide_empty' => false)) : array();
	$categories = is_wp_error($categories) ? array() : array_map(function ($category) {
		return array('term_id' => (int) $category->term_id, 'name' => $category->name);
	}, $categories);

	wp_send_json_success(array(
		'post_id' => $post->ID,
		'post_title' => $post->post_title,
		'post_content' => $post->post_content,
		'post_category' => $post_category,
		'post_type' => $post_type,
		'acf_available' => $acf_available,
		'acf_fields' => $acf_fields,
		'acf_field_types' => $acf_field_types,
		'acf_date_return_formats' => $acf_date_return_formats,
		'categories' => $categories,
	));
}
add_action('wp_ajax_get_post_data', 'get_post_data');



// Handle the form submission for editing a post
function handle_edit_post_submission() {
	if (!isset($_POST['submit_edit'])) {
		return;
	}

	if (!is_user_logged_in()) {
		wp_die('Authentication required.', 'Forbidden', array('response' => 403));
	}

	check_admin_referer('fpm_edit_post', 'fpm_edit_post_nonce');
	if (!fpm_request_values_are_scalar(array('submit_edit', 'edit_post_id', 'post_title', 'post_content', 'post_category', 'time_of_event', 'date_of_event', 'event_access', 'link', 'location', 'duration', 'rate_range', 'how_to_apply'))) {
		wp_die('Invalid post data.', 'Bad Request', array('response' => 400));
	}

	$post_id = fpm_get_positive_int(isset($_POST['edit_post_id']) ? wp_unslash($_POST['edit_post_id']) : '');
	$post = $post_id ? get_post($post_id) : null;
	if (!$post || !in_array($post->post_type, fpm_get_supported_post_types(), true) || !in_array($post->post_status, array('publish', 'pending', 'draft'), true)) {
		wp_die('Invalid post.', 'Bad Request', array('response' => 400));
	}

	if ((int) $post->post_author !== get_current_user_id() || !current_user_can('edit_post', $post_id)) {
            wp_die('You do not have permission to edit this post.');
        }

		$post_title = isset($_POST['post_title']) ? sanitize_text_field(wp_unslash($_POST['post_title'])) : '';
		$post_content = isset($_POST['post_content']) ? wp_kses_post(wp_unslash($_POST['post_content'])) : '';
		$post_category = fpm_get_positive_int(isset($_POST['post_category']) ? wp_unslash($_POST['post_category']) : '');
		$date_of_event = null;
		$acf_field_names = 'events' === $post->post_type ? array('time_of_event', 'date_of_event', 'event_access', 'link') : ('jobs' === $post->post_type ? array('location', 'duration', 'rate_range', 'how_to_apply') : array());
		$acf_definitions = fpm_get_acf_field_definitions($acf_field_names, $post_id);
		$date_field_type = isset($acf_definitions['date_of_event']['type']) && is_string($acf_definitions['date_of_event']['type']) ? $acf_definitions['date_of_event']['type'] : '';
		if ('date_picker' === $date_field_type && isset($_POST['date_of_event'])) {
			$date_of_event = sanitize_text_field(wp_unslash($_POST['date_of_event']));
			if ('' !== $date_of_event) {
				if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $date_of_event)) {
					$date_object = DateTime::createFromFormat('!Y-m-d', $date_of_event);
					if (!$date_object || $date_object->format('Y-m-d') !== $date_of_event) {
						wp_die('Invalid event date.', 'Bad Request', array('response' => 400));
					}
					$date_of_event = $date_object->format('Ymd');
				} elseif (preg_match('/^[0-9]{8}$/', $date_of_event)) {
					$date_object = DateTime::createFromFormat('!Ymd', $date_of_event);
					if (!$date_object || $date_object->format('Ymd') !== $date_of_event) {
						wp_die('Invalid event date.', 'Bad Request', array('response' => 400));
					}
				} else {
					wp_die('Invalid event date.', 'Bad Request', array('response' => 400));
				}
			}
		}
		$taxonomy = fpm_get_post_taxonomy($post->post_type);
		$term = null;
		if ($post_category) {
			$term = taxonomy_exists($taxonomy) ? get_term($post_category, $taxonomy) : null;
		}
		if ('' === $post_title || '' === trim(wp_strip_all_tags($post_content)) || ($post_category && (!$term || is_wp_error($term)))) {
			wp_die('Invalid post data.', 'Bad Request', array('response' => 400));
		}

        $updated_post = [
            'ID' => $post_id,
            'post_title' => $post_title,
            'post_content' => $post_content,
        ];

		$updated = wp_update_post($updated_post, true);
		if (is_wp_error($updated)) {
			wp_die('The post could not be updated.', 'Update Failed', array('response' => 500));
		}

		if ($post_category) {
			$terms_updated = wp_set_post_terms($post_id, array($post_category), $taxonomy);
			if (is_wp_error($terms_updated)) {
				wp_die('The post category could not be updated.', 'Update Failed', array('response' => 500));
			}
		}

        // Update ACF fields based on post type
        $post_type = get_post_type($post_id);

		// ACF returns false when a value is unchanged; do not treat that valid result as a failure.
		if ('events' === $post_type && function_exists('update_field')) {
			if (isset($_POST['time_of_event']) && isset($acf_definitions['time_of_event'])) {
				if (!fpm_update_acf_field_verified('time_of_event', sanitize_text_field(wp_unslash($_POST['time_of_event'])), $post_id, $acf_definitions['time_of_event']['type'])) {
					wp_die('The post fields were updated, but the event details could not be saved. Please verify the post.', 'Update Failed', array('response' => 500));
				}
            }
			if (isset($_POST['date_of_event']) && 'date_picker' === $date_field_type) {
				if (!fpm_update_acf_field_verified('date_of_event', $date_of_event, $post_id, $date_field_type)) {
					wp_die('The post fields were updated, but the event date could not be saved. Please verify the post.', 'Update Failed', array('response' => 500));
				}
            }
			if (isset($_POST['event_access']) && isset($acf_definitions['event_access'])) {
				if (!fpm_update_acf_field_verified('event_access', sanitize_text_field(wp_unslash($_POST['event_access'])), $post_id, $acf_definitions['event_access']['type'])) {
					wp_die('The post fields were updated, but the event access could not be saved. Please verify the post.', 'Update Failed', array('response' => 500));
				}
            }
			if (isset($_POST['link']) && isset($acf_definitions['link'])) {
				if (!fpm_update_acf_field_verified('link', esc_url_raw(wp_unslash($_POST['link'])), $post_id, $acf_definitions['link']['type'])) {
					wp_die('The post fields were updated, but the event link could not be saved. Please verify the post.', 'Update Failed', array('response' => 500));
				}
            }
		} elseif ('jobs' === $post_type && function_exists('update_field')) {
			if (isset($_POST['location']) && isset($acf_definitions['location'])) {
				if (!fpm_update_acf_field_verified('location', sanitize_text_field(wp_unslash($_POST['location'])), $post_id, $acf_definitions['location']['type'])) {
					wp_die('The post fields were updated, but the job location could not be saved. Please verify the post.', 'Update Failed', array('response' => 500));
				}
            }
			if (isset($_POST['duration']) && isset($acf_definitions['duration'])) {
				if (!fpm_update_acf_field_verified('duration', sanitize_text_field(wp_unslash($_POST['duration'])), $post_id, $acf_definitions['duration']['type'])) {
					wp_die('The post fields were updated, but the job duration could not be saved. Please verify the post.', 'Update Failed', array('response' => 500));
				}
            }
			if (isset($_POST['rate_range']) && isset($acf_definitions['rate_range'])) {
				if (!fpm_update_acf_field_verified('rate_range', sanitize_text_field(wp_unslash($_POST['rate_range'])), $post_id, $acf_definitions['rate_range']['type'])) {
					wp_die('The post fields were updated, but the job rate range could not be saved. Please verify the post.', 'Update Failed', array('response' => 500));
				}
            }
			if (isset($_POST['how_to_apply']) && isset($acf_definitions['how_to_apply'])) {
				if (!fpm_update_acf_field_verified('how_to_apply', sanitize_text_field(wp_unslash($_POST['how_to_apply'])), $post_id, $acf_definitions['how_to_apply']['type'])) {
					wp_die('The post fields were updated, but the job application details could not be saved. Please verify the post.', 'Update Failed', array('response' => 500));
				}
            }
        }

		if (isset($_FILES['featured_image'])) {
			$uploadedfile = $_FILES['featured_image'];
			if (!is_array($uploadedfile) || !isset($uploadedfile['error'], $uploadedfile['name'], $uploadedfile['size'], $uploadedfile['tmp_name']) || !is_int($uploadedfile['error']) || !is_int($uploadedfile['size']) || !is_string($uploadedfile['name']) || !is_string($uploadedfile['tmp_name'])) {
				wp_die('The uploaded image is invalid.', 'Upload Failed', array('response' => 400));
			}

			if (UPLOAD_ERR_NO_FILE !== $uploadedfile['error']) {
				if (UPLOAD_ERR_OK !== $uploadedfile['error'] || !is_uploaded_file($uploadedfile['tmp_name']) || $uploadedfile['size'] > wp_max_upload_size()) {
					wp_die('The uploaded image is invalid.', 'Upload Failed', array('response' => 400));
				}

				$file_check = wp_check_filetype_and_ext($uploadedfile['tmp_name'], sanitize_file_name(wp_unslash($uploadedfile['name'])));
				$allowed_mimes = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');
				if (empty($file_check['type']) || !in_array($file_check['type'], $allowed_mimes, true)) {
					wp_die('Only supported image files may be uploaded.', 'Upload Failed', array('response' => 400));
				}
				if (!function_exists('wp_handle_upload')) {
					require_once(ABSPATH . 'wp-admin/includes/file.php');
				}

				$upload_overrides = array('test_form' => false, 'mimes' => array('jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'));
				$movefile = wp_handle_upload($uploadedfile, $upload_overrides);

				if (is_array($movefile) && !isset($movefile['error']) && isset($movefile['file'], $movefile['url'], $movefile['type']) && is_string($movefile['file']) && is_string($movefile['url']) && is_string($movefile['type']) && '' !== $movefile['file'] && '' !== $movefile['url'] && '' !== $movefile['type']) {
					$attachment = array(
						'guid' => $movefile['url'],
						'post_mime_type' => $movefile['type'],
						'post_title' => basename($movefile['file']),
						'post_content' => '',
						'post_status' => 'inherit',
					);

					$attachment_id = wp_insert_attachment($attachment, $movefile['file'], $post_id, true);
					if (is_wp_error($attachment_id) || !is_int($attachment_id) || $attachment_id <= 0) {
						error_log('Frontend Post Management: featured-image attachment creation failed.');
						fpm_cleanup_featured_image_file($movefile['file']);
						wp_die('The post fields were updated, but the featured image could not be attached. Please verify the post before trying again.', 'Upload Failed', array('response' => 500));
					}
					require_once(ABSPATH . 'wp-admin/includes/image.php');
					$attach_data = wp_generate_attachment_metadata($attachment_id, $movefile['file']);
					if (!is_array($attach_data) || empty($attach_data)) {
						error_log('Frontend Post Management: featured-image metadata generation failed.');
						fpm_cleanup_featured_image_attachment($attachment_id, $movefile['file'], is_array($attach_data) ? $attach_data : array());
						wp_die('The post fields were updated, but the featured-image metadata could not be generated. Please verify the post before trying again.', 'Upload Failed', array('response' => 500));
					}

					wp_update_attachment_metadata($attachment_id, $attach_data);
					$stored_metadata = wp_get_attachment_metadata($attachment_id);
					if (!is_array($stored_metadata) || empty($stored_metadata)) {
						error_log('Frontend Post Management: featured-image metadata persistence failed.');
						fpm_cleanup_featured_image_attachment($attachment_id, $movefile['file'], $attach_data);
						wp_die('The post fields were updated, but the featured-image metadata could not be saved. Please verify the post before trying again.', 'Upload Failed', array('response' => 500));
					}

					$previous_thumbnail_id = (int) get_post_thumbnail_id($post_id);
					set_post_thumbnail($post_id, $attachment_id);
					$current_thumbnail_id = (int) get_post_thumbnail_id($post_id);
					if ($current_thumbnail_id !== (int) $attachment_id) {
						if ($previous_thumbnail_id && $current_thumbnail_id !== $previous_thumbnail_id) {
							set_post_thumbnail($post_id, $previous_thumbnail_id);
							$current_thumbnail_id = (int) get_post_thumbnail_id($post_id);
						}

						if ($current_thumbnail_id !== (int) $attachment_id) {
							error_log('Frontend Post Management: featured-image assignment failed.');
							fpm_cleanup_featured_image_attachment($attachment_id, $movefile['file'], $attach_data);
							wp_die('The post fields were updated, but the featured image could not be assigned. Please verify the post before trying again.', 'Upload Failed', array('response' => 500));
						}
					}
				} else {
					error_log('Frontend Post Management: featured-image upload handling failed.');
					wp_die('The post fields were updated, but the featured image could not be processed. Please verify the post before trying again.', 'Upload Failed', array('response' => 400));
				}
			}
		}

        wp_redirect(remove_query_arg('edit_post_id'));
        exit;
}
add_action('template_redirect', 'handle_edit_post_submission');

// Handle the AJAX request to delete a post
function delete_post() {
	if (!check_ajax_referer('fpm_delete_post', 'nonce', false)) {
		wp_send_json_error('Invalid security token', 403);
	}

	if (!is_user_logged_in()) {
		wp_send_json_error('Authentication required', 401);
	}

	$post_id = fpm_get_positive_int(isset($_POST['post_id']) ? wp_unslash($_POST['post_id']) : '');
	$post = $post_id ? get_post($post_id) : null;
	if (!$post || !in_array($post->post_type, fpm_get_supported_post_types(), true) || !in_array($post->post_status, array('publish', 'pending', 'draft'), true)) {
		wp_send_json_error('Invalid post', 400);
	}

	// Keep deletion aligned with the posts shown by [user_posts]; wp_delete_post() retains WordPress trash behavior.
	if ((int) $post->post_author !== get_current_user_id() || !current_user_can('delete_post', $post_id)) {
		wp_send_json_error('Permission denied', 403);
    }

	if (!wp_delete_post($post_id)) {
		wp_send_json_error('The post could not be deleted.', 500);
	}

	wp_send_json_success('Post deleted');
}
add_action('wp_ajax_delete_post', 'delete_post');
