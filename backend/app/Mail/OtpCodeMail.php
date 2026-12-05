<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The login code, by email. */
class OtpCodeMail extends Mailable
{
    use Queueable;

    public function __construct(public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('rides.otp_mail_subject', ['code' => $this->code]));
    }

    public function content(): Content
    {
        return new Content(htmlString: view('mail.otp', ['code' => $this->code])->render());
    }
}
