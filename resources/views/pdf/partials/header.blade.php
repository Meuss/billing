<table>
    <tr>
        {{-- The file carries 12.6pt of clear space at this width; pull it back so the letters sit on the page margin. --}}
        <td><div style="margin: -12.6pt 0 0 -12.6pt;"><img src="{{ $logo }}" style="width: 150pt;" alt="{{ $sender->sender_name }}"></div></td>
        <td class="sender">
            <div class="name">{{ $sender->sender_name }}</div>
            <div>{{ $sender->sender_address_line1 }}</div>
            <div>{{ trim($sender->sender_postal_code.' '.$sender->sender_city) }}@if ($sender->sender_country && $sender->sender_country !== 'CH'), {{ $sender->sender_country }}@endif</div>
            @foreach ([$sender->sender_email, $sender->sender_phone, $sender->sender_website] as $contact)
                @if (filled($contact))<div>{{ $contact }}</div>@endif
            @endforeach
        </td>
    </tr>
</table>
