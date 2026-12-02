@extends('layouts.app')
@section('title', 'Edit group')

@section('content')
<main class="container">
    <div class="page-head">
        <div>
            <h1>Edit {{ $group->name }}</h1>
            <p class="muted">Change the name, who's in it, and which pages it covers.</p>
        </div>
        <a class="btn btn-ghost" href="{{ route('groups.index') }}">&larr; Back to groups</a>
    </div>

    <form method="post" action="{{ route('groups.update', $group) }}" class="card">
        @csrf @method('put')
        @include('groups._form', ['group' => $group])
        <div class="row" style="margin-top:16px">
            <button class="btn btn-primary">Save changes</button>
        </div>
    </form>
</main>
@endsection
