@foreach ($clinic['address'] as $addressLine){{ $addressLine }}<br>@endforeach
@if (! $clinic['address'] && $clinic['location']){{ $clinic['location'] }}<br>@endif
@if ($clinic['phone']){{ $clinic['phone'] }}<br>@endif
@if ($clinic['email']){{ $clinic['email'] }}<br>@endif
@if ($clinic['website']){{ $clinic['website'] }}@endif
