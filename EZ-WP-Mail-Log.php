<?php
/**
 * Plugin Name: EZ-WP-Mail-Log
 * Description: A plugin that logs all outgoing and incoming emails and displays them in an admin page.
 * Version: 1.5
 * Author: SpaceFoon
 * License: MIT
 */

// Hook into wp_mail to log emails
add_action('wp_mail', 'log_email');

/**
 * Function to log email data.
 *
 * @param array $email_args The email arguments.
 */
function log_email($email_args) {
    error_log("wp_mail fired with args: " . print_r($email_args, true)); // Log email arguments for debugging
    $log_file = WP_CONTENT_DIR . '/email-log.json';

    // Prepare email data
    $email_data = [
        'date' => date("Y-m-d H:i:s"),
        'to' => implode(', ', (array)$email_args['to']),
        'from' => isset($email_args['headers']) ? implode(', ', (array)$email_args['headers']) : 'N/A',
        'subject' => $email_args['subject'] ?? 'N/A',
        'headers' => implode(', ', (array)$email_args['headers'] ?? []),
        'message' => $email_args['message'] ?? 'N/A',
        'type' => 'outgoing', // Default to outgoing
    ];

     // Extract email from headers if 'From' is set
    if (isset($email_args['headers'])) {
        foreach ((array)$email_args['headers'] as $header) {
            if (stripos($header, 'From:') === 0) {
                // Extract just the email using a regex
                if (preg_match('/<(.+?)>/', $header, $matches)) {
                    $email_data['from'] = $matches[1]; // Extracted email
                } else {
                    $email_data['from'] = $header; // Fallback in case no email is found
                }
            }
        }
    }

    // Check for incoming emails using the site's domain
    $site_url = parse_url(get_site_url(), PHP_URL_HOST);
    $is_incoming = false;
    foreach ((array)$email_args['to'] as $recipient) {
        if (preg_match("/@{$site_url}$/i", $recipient)) {
            $is_incoming = true;
            break;
        }
    }

    $email_data['type'] = $is_incoming ? 'incoming' : 'outgoing';

    // Read existing log data
    $log_data = [];
    if (file_exists($log_file)) {
        $log_data = json_decode(file_get_contents($log_file), true) ?: [];
    }

    // Add new log entry
    $log_data[] = $email_data;

    // Write log data back to JSON file
    file_put_contents($log_file, json_encode($log_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

// Add a menu item in the admin for email logs
add_action('admin_menu', 'email_log_admin_menu');

function email_log_admin_menu() {
    add_menu_page(
        'EZ WP Mail Log',
        'EZ WP Mail Log',
        'manage_options',
        'email-log',
        'display_email_log',
        'dashicons-email',
        26
    );
}

/**
 * Function to display the email log in a table format.
 */
function display_email_log() {
    $log_file = WP_CONTENT_DIR . '/email-log.json';

    // Check if the log file exists
    if (!file_exists($log_file)) {
        echo '<div class="notice notice-error"><h3>Email log file not found.</h3></div>';
        return;
    }

    // Read the log file contents
    $log_content = file_get_contents($log_file);
    $log_entries = json_decode($log_content, true);

    echo '<div class="wrap">';
    echo '<h1>EZ WP Email Log</h1>';
    echo '<p>Logs all the mail!</p>';
    echo '<table class="widefat fixed" cellspacing="0" style="text-align: left;">';
    echo '<thead><tr><th>Date/Time</th><th>From</th><th>To</th><th>Subject</th><th>Details</th></tr></thead>';
    echo '<tbody>';

    foreach ($log_entries as $entry) {
        // Set the row color based on email type
        $row_color = $entry['type'] === 'incoming' ? 'rgba(255, 99, 71, 0.3)' : 'rgba(144, 238, 144, 0.3)'; // Light red for incoming, light green for outgoing
        
        echo '<tr style="background-color: ' . esc_attr($row_color) . ';">';
        echo "<td>" . esc_html($entry['date']) . "</td>";
        echo "<td>" . esc_html($entry['from']) . "</td>";
        echo "<td>" . esc_html($entry['to']) . "</td>";
        echo "<td>" . esc_html($entry['subject']) . "</td>";
        echo '<td><button class="show-details">Show Details</button></td>';
        echo '</tr>';

        // Display email details
        echo '<tr class="email-details" style="display:none;"><td colspan="5" style="padding: 10px; background-color: #D3D3D3;">';

        // Output message depending on whether it's HTML or plain text
        if (strpos($entry['headers'], 'Content-Type: text/html') !== false) {
            echo $entry['message']; // Output HTML directly
        } else {
            echo nl2br(esc_html($entry['message'])); // For plain text, convert new lines to <br> tags
        }

        echo '</td></tr>';
    }

    echo '</tbody></table>';
    echo '</div>';

    // Add inline script for toggle functionality
    echo '<script>
        document.querySelectorAll(".show-details").forEach(button => {
            button.addEventListener("click", function() {
                var detailsRow = this.closest("tr").nextElementSibling;
                var currentRow = this.closest("tr");
                if (detailsRow) {
                    // Toggle details display
                    detailsRow.style.display = detailsRow.style.display === "none" ? "table-row" : "none";
                    if (currentRow.style.backgroundColor !== "white") {
                        currentRow.style.backgroundColor = "white";
                    }
                }
            });
        });
    </script>';
}
