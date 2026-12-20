<?php

namespace App\Mail;

use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TeamInvitationEmail extends Mailable
{
    use Queueable, SerializesModels;

    public $member;
    public $owner;
    public $acceptUrl;

    public function __construct(TeamMember $member, User $owner)
    {
        $this->member = $member;
        $this->owner = $owner;
        $this->acceptUrl = url('/invite/accept/' . $member->token);
    }

    public function envelope(): Envelope
    {
        $brand = ($this->owner && !empty($this->owner->business_name))
            ? $this->owner->business_name . ' App'
            : config('app.name', 'PENAPICT App');
        return new Envelope(
            subject: 'Undangan bergabung ke ' . $brand,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.team_invitation',
        );
    }
}
