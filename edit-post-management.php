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
	if ('events' === $post_type && function_exists('get_field')) {
		$acf_fields = array(
			'time_of_event' => get_field('time_of_event', $post_id),
			'date_of_event' => get_field('date_of_event', $post_id),
			'event_access' => get_field('event_access', $post_id),
			'link' => get_field('link', $post_id),
		);
	} elseif ('jobs' === $post_type && function_exists('get_field')) {
		$acf_fields = array(
			'location' => get_field('location', $post_id),
			'duration' => get_field('duration', $post_id),
			'rate_range' => get_field('rate_range', $post_id),
			'how_to_apply' => get_field('how_to_apply', $post_id),
		);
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
		'acf_fields' => $acf_fields,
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

		if ('events' === $post_type && function_exists('update_field')) {
            if (isset($_POST['time_of_event'])) {
				update_field('time_of_event', sanitize_text_field(wp_unslash($_POST['time_of_event'])), $post_id);
            }
            if (isset($_POST['date_of_event'])) {
				update_field('date_of_event', sanitize_text_field(wp_unslash($_POST['date_of_event'])), $post_id);
            }
            if (isset($_POST['event_access'])) {
				update_field('event_access', sanitize_text_field(wp_unslash($_POST['event_access'])), $post_id);
            }
            if (isset($_POST['link'])) {
				update_field('link', esc_url_raw(wp_unslash($_POST['link'])), $post_id);
            }
		} elseif ('jobs' === $post_type && function_exists('update_field')) {
            if (isset($_POST['location'])) {
				update_field('location', sanitize_text_field(wp_unslash($_POST['location'])), $post_id);
            }
            if (isset($_POST['duration'])) {
				update_field('duration', sanitize_text_field(wp_unslash($_POST['duration'])), $post_id);
            }
            if (isset($_POST['rate_range'])) {
				update_field('rate_range', sanitize_text_field(wp_unslash($_POST['rate_range'])), $post_id);
            }
            if (isset($_POST['how_to_apply'])) {
				update_field('how_to_apply', sanitize_text_field(wp_unslash($_POST['how_to_apply'])), $post_id);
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

				if ($movefile && !isset($movefile['error'])) {
					$attachment = array(
						'guid' => $movefile['url'],
						'post_mime_type' => $movefile['type'],
						'post_title' => basename($movefile['file']),
						'post_content' => '',
						'post_status' => 'inherit',
					);

					$attachment_id = wp_insert_attachment($attachment, $movefile['file'], $post_id);
					if (is_wp_error($attachment_id) || !$attachment_id) {
						wp_die('The uploaded image could not be attached.', 'Upload Failed', array('response' => 500));
					}
					require_once(ABSPATH . 'wp-admin/includes/image.php');
					$attach_data = wp_generate_attachment_metadata($attachment_id, $movefile['file']);
					if (!empty($attach_data)) {
						wp_update_attachment_metadata($attachment_id, $attach_data);
					}

					set_post_thumbnail($post_id, $attachment_id);
				} else {
					wp_die('The uploaded image could not be processed.', 'Upload Failed', array('response' => 400));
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
