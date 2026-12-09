<!--429.blade.php-->
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>429 - Too Many Requests</title>
    <link rel="icon" type="image/png" href="{{ asset('images/bpi-logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/bpi-logo.png') }}">
    @vite(['resources/css/app.css'])
</head>

<body class="bg-slate-50 flex items-center justify-center min-h-screen p-4 text-center">
    <div class="max-w-md bg-white p-8 rounded-2xl shadow-lg border border-slate-200">
        <div class="text-5xl mb-3">🛡️</div>
        <h1 class="text-2xl font-extrabold text-slate-800">429 - Too Many Requests</h1>
        <p class="text-xs text-slate-500 mt-2">Too many consecutive attempts were received. Please wait a minute before trying again.</p>
        <div class="mt-6">
            <a href="{{ url('/login') }}"
                class="px-5 py-2.5 bg-slate-900 text-white rounded-lg text-xs font-bold">Return to Sign In</a>
        </div>
    </div>
</body>

</html>
