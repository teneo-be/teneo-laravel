<?php

namespace Teneo\Laravel\Tests\Support;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ExampleMailable extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your order',
            tags: ['order', 'shipping'],
            metadata: ['customer' => 'c-1042', 'order' => '4821'],
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>Hello</p>');
    }
}
