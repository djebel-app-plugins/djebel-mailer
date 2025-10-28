<?php
/*
plugin_name: Djebel Mailer
plugin_uri: https://djebel.com/plugins/djebel-mailer
description: Email sending functionality using PHPMailer with filters and actions for extensibility
version: 1.0.0
load_priority: 20
tags: email, mailer, smtp, phpmailer
stable_version: 1.0.0
min_php_ver: 7.4
min_dj_app_ver: 1.0.0
tested_with_dj_app_ver: 1.0.0
author_name: Svetoslav Marinov (Slavi)
company_name: Orbisius
author_uri: https://orbisius.com
text_domain: djebel-mailer
license: gpl2
*/

$obj = Djebel_Plugin_Mailer::getInstance();

// Register filter for sending emails
Dj_App_Hooks::addFilter('app.plugins.mailer.send_email', [$obj, 'sendEmail']);

/**
 * Djebel Mailer Plugin
 *
 * Provides email sending functionality using PHPMailer library.
 * Uses filters and actions for extensibility and separation of concerns.
 *
 * Main Filter:
 * - app.plugins.mailer.send_email - Send email with parameters
 *
 * Extension Points (filters):
 * - app.plugins.mailer.mail_params - Modify mail parameters before sending
 * - app.plugins.mailer.configure_mailer - Configure PHPMailer instance
 * - app.plugins.mailer.default_from - Set default From address
 * - app.plugins.mailer.default_from_name - Set default From name
 *
 * Extension Points (actions):
 * - app.plugins.mailer.before_send - Fired before sending email
 * - app.plugins.mailer.after_send - Fired after sending (includes success/error status)
 *
 * Usage:
 * $params = [
 *     'to' => 'user@example.com',           // Required: Recipient email
 *     'subject' => 'Test Email',            // Required: Email subject
 *     'body' => 'Email content',            // Required: Email body
 *     'from' => 'sender@example.com',       // Optional: Sender email
 *     'from_name' => 'Sender Name',         // Optional: Sender name
 *     'reply_to' => 'reply@example.com',    // Optional: Reply-to address
 *     'reply_to_name' => 'Reply Name',      // Optional: Reply-to name
 *     'cc' => ['cc1@example.com'],          // Optional: CC recipients (array)
 *     'bcc' => ['bcc1@example.com'],        // Optional: BCC recipients (array)
 *     'attachments' => ['/path/to/file'],   // Optional: File attachments (array)
 *     'is_html' => true,                    // Optional: HTML email (default: true)
 * ];
 * $result = Dj_App_Hooks::applyFilter('app.plugins.mailer.send_email', '', $params);
 */
class Djebel_Plugin_Mailer
{
    private $mailer = null;
    private $plugin_id = 'djebel-mailer';

    /**
     * Send email using PHPMailer
     *
     * @param string $content Unused (filter convention)
     * @param array $params Email parameters
     * @return Dj_App_Result Result object with success/error status
     */
    public function sendEmail($content, $params = [])
    {
        $res_obj = new Dj_App_Result();

        try {
            // Validate required parameters
            if (empty($params['to'])) {
                throw new Exception('Recipient email address is required');
            }

            if (empty($params['subject'])) {
                throw new Exception('Email subject is required');
            }

            if (empty($params['body'])) {
                throw new Exception('Email body is required');
            }

            // Apply filter to modify parameters before processing
            $ctx = ['plugin_id' => $this->plugin_id];
            $params = Dj_App_Hooks::applyFilter('app.plugins.mailer.mail_params', $params, $ctx);

            // Initialize PHPMailer
            $this->initMailer();

            // Configure sender
            $this->configureSender($params);

            // Configure recipients
            $this->configureRecipients($params);

            // Set subject and body
            $this->mailer->Subject = $params['subject'];

            $is_html = isset($params['is_html']) ? $params['is_html'] : true;
            $this->mailer->isHTML($is_html);

            if ($is_html) {
                $this->mailer->Body = $params['body'];
                // Generate plain text version from HTML
                $this->mailer->AltBody = strip_tags($params['body']);
            } else {
                $this->mailer->Body = $params['body'];
            }

            // Add attachments if provided
            if (!empty($params['attachments']) && is_array($params['attachments'])) {
                foreach ($params['attachments'] as $attachment) {
                    if (file_exists($attachment)) {
                        $this->mailer->addAttachment($attachment);
                    }
                }
            }

            // Fire before send action
            Dj_App_Hooks::doAction('app.plugins.mailer.before_send', $params, $this->mailer);

            // Send email
            $send_result = $this->mailer->send();

            if (!$send_result) {
                throw new Exception('Failed to send email: ' . $this->mailer->ErrorInfo);
            }

            $res_obj->status(true);
            $res_obj->msg = 'Email sent successfully';

            // Fire after send action (success)
            $after_ctx = ['success' => true, 'params' => $params];
            Dj_App_Hooks::doAction('app.plugins.mailer.after_send', $res_obj, $after_ctx);

        } catch (Exception $e) {
            $res_obj->status(false);
            $res_obj->msg = $e->getMessage();

            // Fire after send action (error)
            $after_ctx = ['success' => false, 'params' => $params, 'error' => $e->getMessage()];
            Dj_App_Hooks::doAction('app.plugins.mailer.after_send', $res_obj, $after_ctx);
        }

        return $res_obj;
    }

    /**
     * Initialize PHPMailer instance
     * Loads library and configures basic settings
     */
    private function initMailer()
    {
        if ($this->mailer !== null) {
            return; // Already initialized
        }

        // Get configuration from app settings
        $options_obj = Dj_App_Options::getInstance();

        // Get PHPMailer directory from config, default to bundled version
        $default_phpmailer_dir = __DIR__ . '/shared/phpmailer-6.9.1';
        $phpmailer_dir = $options_obj->get('plugins.djebel-mailer.phpmailer_dir', $default_phpmailer_dir);
        $phpmailer_dir = Dj_App_Util::removeSlash($phpmailer_dir);

        // Check if SMTP is configured
        $smtp_host = $options_obj->get('plugins.djebel-mailer.smtp_host', '');
        $use_smtp = !empty($smtp_host);

        // Load PHPMailer library
        if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            require_once $phpmailer_dir . '/PHPMailer.php';
            require_once $phpmailer_dir . '/Exception.php';

            // Only load SMTP class if SMTP host is configured
            if ($use_smtp && !class_exists('PHPMailer\PHPMailer\SMTP')) {
                require_once $phpmailer_dir . '/SMTP.php';
            }
        }

        $this->mailer = new PHPMailer\PHPMailer\PHPMailer(true);

        // Configure SMTP if host is provided
        if ($use_smtp) {
            $this->mailer->isSMTP();
            $this->mailer->Host = $smtp_host;
            $this->mailer->Port = $options_obj->get('plugins.djebel-mailer.smtp_port', 25);

            $smtp_auth = $options_obj->isEnabled('plugins.djebel-mailer.smtp_auth');
            if ($smtp_auth) {
                $this->mailer->SMTPAuth = true;
                $this->mailer->Username = $options_obj->get('plugins.djebel-mailer.smtp_username', '');
                $this->mailer->Password = $options_obj->get('plugins.djebel-mailer.smtp_password', '');
            }

            $smtp_secure = $options_obj->get('plugins.djebel-mailer.smtp_secure', '');
            if (!empty($smtp_secure)) {
                $this->mailer->SMTPSecure = $smtp_secure; // 'tls' or 'ssl'
            }

            // Debug mode
            $smtp_debug = $options_obj->get('plugins.djebel-mailer.smtp_debug', 0);
            $this->mailer->SMTPDebug = (int) $smtp_debug;
        } else {
            // Use PHP mail() function
            $this->mailer->isMail();
        }

        // Set charset
        $charset = $options_obj->get('plugins.djebel-mailer.charset', 'UTF-8');
        $this->mailer->CharSet = $charset;

        // Configure DKIM signing if enabled
        $dkim_domain = $options_obj->get('plugins.djebel-mailer.dkim_domain', '');
        $dkim_selector = $options_obj->get('plugins.djebel-mailer.dkim_selector', '');

        // Support both file path and key content
        $dkim_private_key = $options_obj->get('plugins.djebel-mailer.dkim_private_key', '');
        $dkim_private_string = $options_obj->get('plugins.djebel-mailer.dkim_private_string', '');

        if (!empty($dkim_domain) && !empty($dkim_selector)) {
            $has_key = !empty($dkim_private_key) || !empty($dkim_private_string);

            if ($has_key) {
                $this->mailer->DKIM_domain = $dkim_domain;
                $this->mailer->DKIM_selector = $dkim_selector;

                // Use string if provided (takes precedence), otherwise use file path
                if (!empty($dkim_private_string)) {
                    $this->mailer->DKIM_private_string = $dkim_private_string;
                } else {
                    $this->mailer->DKIM_private = $dkim_private_key;
                }

                // Optional DKIM settings
                $dkim_passphrase = $options_obj->get('plugins.djebel-mailer.dkim_passphrase', '');
                if (!empty($dkim_passphrase)) {
                    $this->mailer->DKIM_passphrase = $dkim_passphrase;
                }

                $dkim_identity = $options_obj->get('plugins.djebel-mailer.dkim_identity', '');
                if (!empty($dkim_identity)) {
                    $this->mailer->DKIM_identity = $dkim_identity;
                }
            }
        }

        // Allow external configuration via filter
        $ctx = ['plugin_id' => $this->plugin_id];
        $this->mailer = Dj_App_Hooks::applyFilter('app.plugins.mailer.configure_mailer', $this->mailer, $ctx);
    }

    /**
     * Configure email sender (From address)
     *
     * @param array $params Email parameters
     */
    private function configureSender($params)
    {
        $options_obj = Dj_App_Options::getInstance();

        // Get From address (params > config > filter)
        $from = !empty($params['from']) ? $params['from'] : '';

        if (empty($from)) {
            $from = $options_obj->get('plugins.djebel-mailer.default_from', '');
        }

        if (empty($from)) {
            $ctx = ['params' => $params];
            $from = Dj_App_Hooks::applyFilter('app.plugins.mailer.default_from', '', $ctx);
        }

        if (empty($from)) {
            throw new Exception('From email address is required');
        }

        // Get From name (params > config > filter)
        $from_name = !empty($params['from_name']) ? $params['from_name'] : '';

        if (empty($from_name)) {
            $from_name = $options_obj->get('plugins.djebel-mailer.default_from_name', '');
        }

        if (empty($from_name)) {
            $ctx = ['params' => $params];
            $from_name = Dj_App_Hooks::applyFilter('app.plugins.mailer.default_from_name', '', $ctx);
        }

        $this->mailer->setFrom($from, $from_name);

        // Configure Reply-To if provided
        if (!empty($params['reply_to'])) {
            $reply_to_name = !empty($params['reply_to_name']) ? $params['reply_to_name'] : '';
            $this->mailer->addReplyTo($params['reply_to'], $reply_to_name);
        }
    }

    /**
     * Configure email recipients (To, CC, BCC)
     *
     * @param array $params Email parameters
     */
    private function configureRecipients($params)
    {
        // Add primary recipient(s)
        $to = $params['to'];

        if (is_string($to)) {
            $this->mailer->addAddress($to);
        } elseif (is_array($to)) {
            foreach ($to as $recipient) {
                if (is_string($recipient)) {
                    $this->mailer->addAddress($recipient);
                } elseif (is_array($recipient) && !empty($recipient['email'])) {
                    $name = !empty($recipient['name']) ? $recipient['name'] : '';
                    $this->mailer->addAddress($recipient['email'], $name);
                }
            }
        }

        // Add CC recipients
        if (!empty($params['cc'])) {
            $cc = is_array($params['cc']) ? $params['cc'] : [$params['cc']];
            foreach ($cc as $cc_email) {
                $this->mailer->addCC($cc_email);
            }
        }

        // Add BCC recipients
        if (!empty($params['bcc'])) {
            $bcc = is_array($params['bcc']) ? $params['bcc'] : [$params['bcc']];
            foreach ($bcc as $bcc_email) {
                $this->mailer->addBCC($bcc_email);
            }
        }
    }

    /**
     * Singleton pattern - ensure only one instance exists
     *
     * @return static
     */
    public static function getInstance()
    {
        static $instance = null;

        if (is_null($instance)) {
            $instance = new static();
        }

        return $instance;
    }
}
