<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>@yield('title','Operations') · {{config('apon.admin_brand')}}</title><link rel="stylesheet" href="{{asset('admin-assets/workspace.css')}}"></head><body>
<a class="skip" href="#main">Skip to content</a><div class="shell">
<aside class="sidebar"><a class="brand" href="{{\App\Support\AdminAccess::home(auth()->user())}}"><span class="brand-icon">✚</span><span>{{config('apon.admin_brand')}}<small>MENTO SOFTWARE</small></span></a><div class="workspace-label">MANAGEMENT WORKSPACE</div>
@php
$navigation=[
 ['Operations',[['overview','/admin','Overview','⌂','overview'],['accounts','/admin/accounts','Consumers','◎','accounts'],['catalogue','/admin/medicines','Medicine catalogue','▤','catalogue'],['subscriptions','/admin/subscriptions','Subscriptions','◈','subscriptions']]],
 ['Partner network',[['pharmacies','/admin/pharmacies','Pharmacies','▣','partners-manage'],['requests','/admin/requests','Refill requests','↔','partners-read']]],
 ['Business management',[['tickets','/admin/tickets','Support centre','☏','tickets'],['content','/admin/content','Content & notices','▧','content'],['finance','/admin/finance','Finance · sandbox','◉','finance'],['settings','/admin/settings','App & plan settings','⚙','settings'],['services','/admin/services','Service access','◈','settings']]],
 ['Governance',[['staff','/admin/staff','Staff & permissions','♙','staff'],['audit','/admin/audit','Audit log','≡','audit'],['monitor','/admin/monitor','Monitoring','◴','monitor'],['system','/admin/system','System & readiness','⚙','system']]]
];
@endphp
<nav aria-label="Administration">@foreach($navigation as [$group,$items])
@if(collect($items)->contains(fn($item)=>\App\Support\AdminAccess::allows(auth()->user(),$item[4])))
<div class="nav-group">{{$group}}</div>@foreach($items as [$key,$url,$label,$symbol,$permission])@if(\App\Support\AdminAccess::allows(auth()->user(),$permission))<a href="{{$url}}" @if($section===$key || (in_array($section,['edit','import'])&&$key==='catalogue')) aria-current="page" @endif><span class="nav-icon" aria-hidden="true">{{$symbol}}</span>{{$label}}</a>@endif @endforeach
@endif @endforeach</nav>
<div class="side-bottom"><div class="env"><span class="dot"></span> Restricted staging</div><small>Sample data only · Admin V12</small></div></aside>
<div class="body"><header class="topbar"><div><span class="crumb">Workspace / </span><strong>@yield('title','Overview')</strong></div><div class="top-actions"><span class="admin-label">{{\App\Support\AdminAccess::ROLES[\App\Support\AdminAccess::role(auth()->user())]??'Super Admin'}}</span><form action="/admin/logout" method="post">@csrf<button class="button outline">Sign out</button></form></div></header><main id="main" tabindex="-1">
@if(session('status'))<div role="status" class="notice success">{{session('status')}}</div>@endif
@if($errors->any())<div role="alert" class="notice error"><strong>Please check the following:</strong><ul>@foreach($errors->all() as $error)<li>{{$error}}</li>@endforeach</ul></div>@endif
@yield('content')
</main><footer>© Mento Software · Admin V12 / API v1 <span>Clinical data excluded from operations workspace</span></footer></div></div></body></html>
