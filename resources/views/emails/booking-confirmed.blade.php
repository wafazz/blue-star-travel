<x-mail::message>
# Your booking is confirmed 🎉

Hi {{ $customerName ?: 'there' }},

Good news: booking **{{ $booking->booking_no }}** is confirmed. Your invoice and travel voucher are attached to this email.

<x-mail::table>
| | |
|:--|:--|
| Package | {{ $packageName ?: '—' }} |
@if ($travelDate)
| Travel date | {{ $travelDate->format('d M Y') }}{{ $returnDate ? ' – ' . $returnDate->format('d M Y') : '' }} |
@endif
| Travellers | {{ $pax }} |
| Total | RM {{ number_format($total, 2) }} |
| Paid | RM {{ number_format($paid, 2) }} |
| Balance | RM {{ number_format($balance, 2) }} |
</x-mail::table>

Please bring your travel voucher on the day you travel. If anything above looks wrong, reply to this email or contact your travel agent.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
