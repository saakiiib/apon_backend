@extends('layout')
@section('title','Test pharmacy sign in')
@section('content')<div class="card" style="max-width:480px;margin:auto"><h1>Pharmacy partner</h1><p>Staging simulation only.</p><form method="post" action="/partner/login">@csrf<label>Email</label><input name="email" type="email" required><label>Password</label><input name="password" type="password" required><p><button>Sign in</button></p></form></div>@endsection
