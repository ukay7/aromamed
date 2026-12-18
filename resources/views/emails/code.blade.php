@extends('emails.layout')

@section('body')
<p style="margin:0 0 14px;">Hi {{ $name }},</p>
<p style="margin:0 0 18px;">{{ $purpose === 'reset' ? 'Use this code to set a new password for your account.' : 'Use this code to verify your email and finish creating your account.' }}</p>
<p style="margin:0 0 18px;text-align:center;"><span style="display:inline-block;padding:14px 24px;border-radius:12px;background:#fcf5f9;border:1px solid #ead2e2;font-size:30px;letter-spacing:8px;font-weight:bold;color:#8f2873;">{{ $code }}</span></p>
<p style="margin:0;color:#7d6577;font-size:13px;">The code works for {{ $minutes }} minutes. If you did not ask for it, you can ignore this email.</p>
@endsection
