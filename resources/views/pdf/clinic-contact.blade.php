<strong>{{ $clinic['legal_name'] ?: $clinic['name'] }}</strong><br>
@foreach ($clinic['address'] as $line){{ $line }}<br>@endforeach
@if (! $clinic['address'] && $clinic['location']){{ $clinic['location'] }}<br>@endif
@if ($clinic['phone']){{ $clinic['phone'] }}<br>@endif
@if ($clinic['email']){{ $clinic['email'] }}<br>@endif
@if ($clinic['website']){{ $clinic['website'] }}<br>@endif
@if ($clinic['tax_number'])HST / GST {{ $clinic['tax_number'] }}@endif
