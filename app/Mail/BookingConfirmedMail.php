<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\BookingDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/** Sent to the customer when HQ confirms a booking, with the invoice and travel voucher attached. */
class BookingConfirmedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param  BookingDocument[]  $documents */
    public function __construct(public Booking $booking, public array $documents = [])
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Booking {$this->booking->booking_no} confirmed — " . config('app.name'));
    }

    public function content(): Content
    {
        $this->booking->loadMissing(['customer', 'package', 'packageDate']);

        return new Content(markdown: 'emails.booking-confirmed', with: [
            'customerName' => $this->booking->customer?->name,
            'packageName' => $this->booking->package?->title,
            'travelDate' => $this->booking->travel_date ?? $this->booking->packageDate?->depart_date,
            'returnDate' => $this->booking->return_date ?? $this->booking->packageDate?->return_date,
            'pax' => $this->booking->total_pax,
            'total' => (float) $this->booking->total_amount,
            'paid' => (float) $this->booking->paid_amount,
            'balance' => $this->booking->balance(),
        ]);
    }

    public function attachments(): array
    {
        return collect($this->documents)
            ->filter(fn ($doc) => $doc && Storage::disk('local')->exists($doc->file_path))
            ->map(fn ($doc) => Attachment::fromStorageDisk('local', $doc->file_path)
                ->as(($doc->title ?: 'document') . '.pdf')->withMime('application/pdf'))
            ->values()->all();
    }
}
