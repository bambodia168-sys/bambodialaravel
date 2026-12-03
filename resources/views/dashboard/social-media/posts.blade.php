@extends('layouts.dashboard')
@section('title','All Social Media Posts')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>All Posts</h1><p>Drafts and publication history.</p></div><a class="btn primary" href="{{ route('dashboard.social-media.create') }}">Create Post</a></div>
<section class="panel smm-panel">
<form method="get" class="smm-actions"><label for="smm-search" class="sr-only">Search posts</label><input id="smm-search" name="q" maxlength="100" placeholder="Search posts" value="{{ $filters['q'] ?? '' }}"><label for="smm-status" class="sr-only">Status</label><select id="smm-status" name="status"><option value="">All statuses</option>@foreach(\App\Models\SocialMediaPost::STATUSES as $key=>$label)<option value="{{ $key }}" @selected(($filters['status'] ?? '')===$key)>{{ $label }}</option>@endforeach</select><button class="btn subtle">Filter</button></form>
@include('dashboard.social-media.table')
<x-pagination :paginator="$posts" :always="true"/>
</section>
@endsection
