<div class="client">
    <div class="name">{{ $client->name }}</div>
    @if (filled($client->contact_person))<div>{{ $client->contact_person }}</div>@endif
    <div>{{ $client->address_line1 }}</div>
    @if (filled($client->address_line2))<div>{{ $client->address_line2 }}</div>@endif
    <div>{{ trim($client->postal_code.' '.$client->city) }}</div>
    @if ($client->country && $client->country !== 'CH')<div>{{ $client->country }}</div>@endif
</div>
