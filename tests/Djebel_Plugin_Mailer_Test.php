<?php
/**
 * Unit tests for Djebel_Plugin_Mailer. The shared test runner has loaded the framework and the
 * plugin by the time this runs. No test can send an email: a send goes to a server that refuses
 * at once, or stops before it connects.
 */

use PHPUnit\Framework\TestCase;

class Djebel_Plugin_Mailer_Test extends TestCase
{
    private $last_ctx = [];

    /**
     * Points the mailer at a server that refuses at once, with a sender, so a send gets as far as
     * connecting.
     */
    public function filterConfigUnreachableSmtp($config, $ctx = [])
    {
        // Port 1 on this machine refuses the connection at once
        $config['smtp_host'] = '127.0.0.1';
        $config['smtp_port'] = 1;
        $config['from_email'] = 'site@example.com';

        return $config;
    }

    public function recordCtx($ctx = [])
    {
        $this->last_ctx = $ctx;
    }

    /**
     * Pins that a send gets past the before_send action to the server, and that a listener there
     * hears the email.
     */
    public function testBeforeSendListenerHearsTheEmail(): void
    {
        $mailer_obj = Djebel_Plugin_Mailer::getInstance();

        $mail_params = [
            'to' => 'reader@example.com',
            'subject' => 'Hello',
            'body' => 'Hello there',
            'is_html' => false,
        ];

        Dj_App_Hooks::addFilter('app.plugins.mailer.config', [$this, 'filterConfigUnreachableSmtp']);
        Dj_App_Hooks::addAction('app.plugins.mailer.before_send', [$this, 'recordCtx']);

        try {
            $send_res_obj = $mailer_obj->sendEmail('', $mail_params);
        } finally {
            $is_config_removed = Dj_App_Hooks::removeFilter('app.plugins.mailer.config', [$this, 'filterConfigUnreachableSmtp']);
            $is_record_removed = Dj_App_Hooks::removeAction('app.plugins.mailer.before_send', [$this, 'recordCtx']);
        }

        $this->assertTrue($is_config_removed, 'the config listener came off');
        $this->assertTrue($is_record_removed, 'the recording listener came off');
        $this->assertSame('reader@example.com', $this->last_ctx['params']['to']);
        $this->assertTrue($send_res_obj->isError(), 'no email can leave a test');
    }

    /**
     * Pins that an after_send listener gets one $ctx holding the send's result and the email, here
     * for an email refused before it connects.
     */
    public function testAfterSendListenerGetsTheResult(): void
    {
        $mailer_obj = Djebel_Plugin_Mailer::getInstance();

        $mail_params = [
            'subject' => 'Hello',
            'body' => 'Hello there',
        ];

        Dj_App_Hooks::addAction('app.plugins.mailer.after_send', [$this, 'recordCtx']);

        try {
            $send_res_obj = $mailer_obj->sendEmail('', $mail_params);
        } finally {
            $is_record_removed = Dj_App_Hooks::removeAction('app.plugins.mailer.after_send', [$this, 'recordCtx']);
        }

        $this->assertTrue($is_record_removed, 'the recording listener came off');
        $this->assertTrue($send_res_obj->isError(), 'an email with no recipient is refused');
        $this->assertSame($send_res_obj, $this->last_ctx['res_obj']);
        $this->assertSame('Hello', $this->last_ctx['params']['subject']);
    }
}
