<x-layout title="Sign in">
<form method="post" action="{{ route('login') }}" class="panel mx-auto mt-12 max-w-sm space-y-5">
@csrf
<h1 class="text-2xl font-bold">Administrator sign in</h1>
<label>Email<input required type="email" name="email" autocomplete="username" value="{{ old('email') }}"></label>
<label>Password<input required type="password" name="password" autocomplete="current-password"></label>
<button class="primary w-full">Sign in</button>
</form>
</x-layout>
