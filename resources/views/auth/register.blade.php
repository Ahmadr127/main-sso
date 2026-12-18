@extends('layouts.auth')

@section('title', 'Register - Sistem')

@section('content')
<div class="w-full max-w-lg px-6 py-10">
    <div class="bg-white rounded-2xl shadow-xl p-8">
        <div class="mb-6 text-center">
            <img src="{{ asset('images/logo.png') }}" alt="Logo" class="h-14 mx-auto mb-3" />
            <h1 class="text-2xl font-bold text-gray-800">Daftar Akun</h1>
            <p class="text-sm text-gray-500">Buat akun pengguna baru</p>
        </div>

        @if($errors->any())
        <div class="mb-5 bg-red-50 border-l-4 border-red-500 p-3 rounded text-sm text-red-700">
            <ul class="list-disc list-inside space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <form action="{{ route('register') }}" method="POST" class="space-y-4">
            @csrf

            <div>
                <label for="name" class="block text-sm font-semibold text-gray-700 mb-1">Nama Lengkap</label>
                <input id="name" name="name" type="text" required value="{{ old('name') }}"
                       class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 focus:outline-none focus:border-green-600 focus:ring-4 focus:ring-green-500/20">
            </div>

            <div>
                <label for="nik" class="block text-sm font-semibold text-gray-700 mb-1">NIK (Opsional)</label>
                <input id="nik" name="nik" type="text" value="{{ old('nik') }}"
                       class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 focus:outline-none focus:border-green-600 focus:ring-4 focus:ring-green-500/20">
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="username" class="block text-sm font-semibold text-gray-700 mb-1">Username</label>
                    <input id="username" name="username" type="text" required value="{{ old('username') }}"
                           class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 focus:outline-none focus:border-green-600 focus:ring-4 focus:ring-green-500/20">
                </div>
                <div>
                    <label for="email" class="block text-sm font-semibold text-gray-700 mb-1">Email</label>
                    <input id="email" name="email" type="email" required value="{{ old('email') }}"
                           class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 focus:outline-none focus:border-green-600 focus:ring-4 focus:ring-green-500/20">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="password" class="block text-sm font-semibold text-gray-700 mb-1">Password</label>
                    <input id="password" name="password" type="password" required
                           class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 focus:outline-none focus:border-green-600 focus:ring-4 focus:ring-green-500/20">
                </div>
                <div>
                    <label for="password_confirmation" class="block text-sm font-semibold text-gray-700 mb-1">Konfirmasi Password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required
                           class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 focus:outline-none focus:border-green-600 focus:ring-4 focus:ring-green-500/20">
                </div>
            </div>

            <button type="submit"
                    class="w-full rounded-xl bg-gradient-to-r from-green-600 to-green-700 text-white font-bold py-3 shadow-lg hover:shadow-xl transition-all">
                <i class="fas fa-user-plus mr-2"></i> Daftar
            </button>
        </form>

        <div class="mt-6 text-center text-sm text-gray-500">
            Sudah punya akun? <a href="{{ route('login') }}" class="text-green-600 hover:text-green-700 font-medium">Masuk di sini</a>
        </div>
    </div>
</div>
@endsection
