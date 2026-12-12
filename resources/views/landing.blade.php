@extends('layout')
@section('content')
<section class="hero"><div class="brandmark" aria-hidden="true">♡</div><p class="small">PERSONAL &amp; FAMILY CARE · DEVELOPMENT PREVIEW</p><h1>Your health, always with you.</h1><p>One thoughtful place for your daily medicine routine, personal records and family care. আপনার স্বাস্থ্য, সবসময় আপনার সাথে।</p><p>Staging preview only. No real health records, payments or medicine orders.</p></section>
@if($intro=\App\Support\Operations::published('landing_intro'))<section class="card"><p style="white-space:pre-wrap">{{$intro}}</p></section>@endif
<div class="grid"><section class="card"><p class="eyebrow">01 / DAILY ROUTINE</p><h2>Remember with confidence</h2><p>Local medication reminders and history, with stock tracking.</p></section><section class="card"><p class="eyebrow">02 / PERSONAL CARE</p><h2>Keep records organised</h2><p>Fictional-data Premium vault and health diary preview.</p></section><section class="card"><p class="eyebrow">03 / CARE CIRCLE</p><h2>Choose what to share</h2><p>Limited, revocable test reading invitations when enabled.</p></section></div>
<div class="card"><h2>Staging access</h2><p>For authorised development testers only. HealthOS does not diagnose, prescribe or replace medical advice.</p><a class="btn" href="/admin/login">Operations sign in</a> <a href="/partner/login">Pharmacy partner sign in</a></div>
@endsection
