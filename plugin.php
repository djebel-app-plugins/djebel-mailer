<?php
/*
dj_plugin_name: Djebel Mailer
dj_plugin_uri: https://djebel.com/plugins/djebel-mailer
dj_description: Email sending functionality using PHPMailer with filters and actions for extensibility
dj_version: 1.0.0
dj_load_priority: 20
dj_tags: email, mailer, smtp, phpmailer
dj_stable_version: 1.0.0
dj_min_php_ver: 7.4
dj_min_dj_app_ver: 1.0.0
dj_tested_with_dj_app_ver: 1.0.0
dj_author_name: Svetoslav Marinov (Slavi)
dj_company_name: Orbisius
dj_author_uri: https://orbisius.com
dj_text_domain: djebel-mailer
dj_license: gpl2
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
 * - app.plugins.mailer.config - Modify final config (defaults merged with the site's settings)
 * - app.plugins.mailer.mail_params - Modify mail parameters before sending
 * - app.plugins.mailer.configure_mailer - Configure PHPMailer instance
 * - app.plugins.mailer.from - Modify From email address before sending
 * - app.plugins.mailer.from_name - Modify From name before sending
 *
 * Extension Points (actions):
 * - app.plugins.mailer.before_send - Fired before sending email, $ctx carries params
 * - app.plugins.mailer.after_send - Fired after sending, $ctx carries params and res_obj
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
    private $config = [];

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
            // Apply filter to modify parameters before validation
            $ctx = [ 'plugin_id' => $this->plugin_id, ];
            $params = Dj_App_Hooks::applyFilter('app.plugins.mailer.mail_params', $params, $ctx);

            // Validate required parameters after filter
            if (empty($params['to'])) {
                throw new Exception('Recipient email address is required');
            }

            if (empty($params['subject'])) {
                throw new Exception('Email subject is required');
            }

            if (empty($params['body'])) {
                throw new Exception('Email body is required');
            }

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

            // A listener refuses the send by throwing; the catch below reports it
            $ctx['params'] = $params;
            Dj_App_Hooks::doAction('app.plugins.mailer.before_send', $ctx);

            // Send email
            $send_result = $this->mailer->send();

            if (!$send_result) {
                throw new Exception('Failed to send email: ' . $this->mailer->ErrorInfo);
            }

            $res_obj->status(true);
            $res_obj->msg = 'Email sent successfully';
        } catch (Exception $e) {
            $res_obj->status(false);
            $res_obj->msg = $e->getMessage();
        }

        // Fired after the try, so a listener that throws can't turn a sent email into a failed one
        $after_ctx = [
            'plugin_id' => $this->plugin_id,
            'params' => $params,
            'res_obj' => $res_obj,
        ];

        Dj_App_Hooks::doAction('app.plugins.mailer.after_send', $after_ctx);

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

        // Set defaults
        $defaults = [
            'phpmailer_dir' => __DIR__ . '/shared/phpmailer',
            'smtp_host' => '',
            'smtp_port' => 25,
            'smtp_auth' => false,
            'smtp_username' => '',
            'smtp_password' => '',
            'smtp_secure' => '',
            'smtp_debug' => 0,
            'charset' => 'UTF-8',
            'from_email' => '',
            'from_name' => '',
            'reply_to' => '',
            'reply_to_name' => '',
            'dkim_domain' => '',
            'dkim_selector' => '',
            'dkim_private_key' => '',
            'dkim_private_string' => '',
            'dkim_passphrase' => '',
            'dkim_identity' => '',
        ];

        // Get the plugin's settings
        $section_config = $options_obj->getSection('plugins.djebel-mailer');

        // Merge defaults with the site's settings
        $config = array_merge($defaults, $section_config->toArray());

        // Apply filter to modify final configuration
        $ctx = [ 'plugin_id' => $this->plugin_id, ];
        $config = Dj_App_Hooks::applyFilter('app.plugins.mailer.config', $config, $ctx);

        // Get PHPMailer directory and normalize
        $phpmailer_dir = Dj_App_Util::removeSlash($config['phpmailer_dir']);

        // Check if SMTP is configured
        $use_smtp = !empty($config['smtp_host']);

        // Load PHPMailer library
        if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            require_once $phpmailer_dir . '/PHPMailer.php';
            require_once $phpmailer_dir . '/Exception.php';

            // Only load SMTP class if SMTP host is configured
            if ($use_smtp && !class_exists('PHPMailer\PHPMailer\SMTP')) {
                require_once $phpmailer_dir . '/SMTP.php';
            }
        }

        // Initialize PHPMailer with exceptions enabled (true)
        // This allows us to catch errors with try/catch instead of checking return values
        $this->mailer = new PHPMailer\PHPMailer\PHPMailer(true);

        // Configure SMTP if host is provided
        if ($use_smtp) {
            $this->mailer->isSMTP();
            $this->mailer->Host = $config['smtp_host'];
            $this->mailer->Port = $config['smtp_port'];

            if (!empty($config['smtp_auth'])) {
                $this->mailer->SMTPAuth = true;
                $this->mailer->Username = $config['smtp_username'];
                $this->mailer->Password = $config['smtp_password'];
            }

            if (!empty($config['smtp_secure'])) {
                $secure = strtolower($config['smtp_secure']);

                // Only accept valid values (tls or ssl)
                if (!in_array($secure, ['tls', 'ssl'])) {
                    throw new Exception('Invalid smtp_secure value. Must be "tls" or "ssl"');
                }

                $this->mailer->SMTPSecure = $secure;
            }

            // Debug mode
            $this->mailer->SMTPDebug = (int) $config['smtp_debug'];
        } else {
            // Use PHP mail() function
            $this->mailer->isMail();
        }

        // Set charset
        $this->mailer->CharSet = $config['charset'];

        // Configure DKIM signing if enabled
        if (!empty($config['dkim_domain']) && !empty($config['dkim_selector'])) {
            $has_key = !empty($config['dkim_private_key']) || !empty($config['dkim_private_string']);

            if ($has_key) {
                $this->mailer->DKIM_domain = $config['dkim_domain'];
                $this->mailer->DKIM_selector = $config['dkim_selector'];

                // Use string if provided (takes precedence), otherwise use file path
                if (!empty($config['dkim_private_string'])) {
                    $this->mailer->DKIM_private_string = $config['dkim_private_string'];
                } else {
                    $this->mailer->DKIM_private = $config['dkim_private_key'];
                }

                // Optional DKIM settings
                if (!empty($config['dkim_passphrase'])) {
                    $this->mailer->DKIM_passphrase = $config['dkim_passphrase'];
                }

                if (!empty($config['dkim_identity'])) {
                    $this->mailer->DKIM_identity = $config['dkim_identity'];
                }
            }
        }

        // Store config for later use (e.g., in configureSender)
        $this->config = $config;

        // Allow external configuration via filter
        $ctx = [ 'plugin_id' => $this->plugin_id, ];
        $this->mailer = Dj_App_Hooks::applyFilter('app.plugins.mailer.configure_mailer', $this->mailer, $ctx);
    }

    /**
     * Configure email sender (From address)
     *
     * @param array $params Email parameters
     */
    private function configureSender($params)
    {
        // Get From address from params or config
        $from = empty($params['from']) ? '' : $params['from'];

        if (empty($from) && !empty($this->config['from_email'])) {
            $from = $this->config['from_email'];
        }

        // Apply filter to allow modification/override
        $ctx = [ 'params' => $params, ];
        $from = Dj_App_Hooks::applyFilter('app.plugins.mailer.from', $from, $ctx);

        // Validate after filter
        if (empty($from)) {
            throw new Exception('From email address is required');
        }

        // Get From name from params or config
        $from_name = empty($params['from_name']) ? '' : $params['from_name'];

        if (empty($from_name) && !empty($this->config['from_name'])) {
            $from_name = $this->config['from_name'];
        }

        // Apply filter to allow modification/override
        $from_name = Dj_App_Hooks::applyFilter('app.plugins.mailer.from_name', $from_name, $ctx);

        $this->mailer->setFrom($from, $from_name);

        // Configure Reply-To: per-send params win over the site's configured default
        $reply_to = empty($params['reply_to']) ? '' : $params['reply_to'];

        if (empty($reply_to) && !empty($this->config['reply_to'])) {
            $reply_to = $this->config['reply_to'];
        }

        if (!empty($reply_to)) {
            $reply_to_name = empty($params['reply_to_name']) ? '' : $params['reply_to_name'];

            if (empty($reply_to_name) && !empty($this->config['reply_to_name'])) {
                $reply_to_name = $this->config['reply_to_name'];
            }

            $this->mailer->addReplyTo($reply_to, $reply_to_name);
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
                    $name = empty($recipient['name']) ? '' : $recipient['name'];

                    $this->mailer->addAddress($recipient['email'], $name);
                }
            }
        }

        // Add CC recipients
        if (!empty($params['cc'])) {
            $cc = is_array($params['cc']) ? $params['cc'] : [ $params['cc'], ];

            foreach ($cc as $cc_email) {
                $this->mailer->addCC($cc_email);
            }
        }

        // Add BCC recipients
        if (!empty($params['bcc'])) {
            $bcc = is_array($params['bcc']) ? $params['bcc'] : [ $params['bcc'], ];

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
