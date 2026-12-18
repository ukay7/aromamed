@extends('account.layout')
@section('title', $title)
@section('content')
<section class="box"><h2>{{ $title }}</h2><p class="box-muted">{{ $text }}</p><p style="margin:14px 0 0"><a class="btn btn-ghost" href="{{ url($link) }}">Back</a></p></section>
@endsection
