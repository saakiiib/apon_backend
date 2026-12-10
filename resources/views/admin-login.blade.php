@extends('layout')
@section('title','Operations sign in')
@section('content')
<div class="card" style="max-width:460px;margin:50px auto"><h1>Operations sign in</h1><p class="small">Authorised administrators only.</p><form method="post" action="/admin/login">@csrf<label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" required><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required><p><button>Sign in</button></p></form></div>
@endsection
