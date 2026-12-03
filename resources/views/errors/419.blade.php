<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Session expired — {{ config('app.name', 'Deep Griha Academy') }}</title>
    <link href="{{ asset('css/bootstrap.min.css') }}" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container py-5" style="max-width:560px;">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-3">Your login session expired</h1>
                <p>The page was open for a long time, so for safety you were logged out before your changes could be saved.</p>
                <p class="mb-4"><strong>Your entries are not lost.</strong> Marks, remarks, learning standards and activity details are kept on this device.
                    Go back to the page, log in again if asked, and click <strong>Restore</strong> on the yellow message at the top.</p>
                {{-- Reload the form page fresh (not from the back-button cache, which would
                     still carry the expired security token). --}}
                <button type="button" class="btn btn-primary me-2"
                    onclick="if (document.referrer) { location.href = document.referrer; } else { history.back(); }">Go back to the page</button>
                <a href="{{ url('/home') }}" class="btn btn-outline-secondary">Dashboard</a>
            </div>
        </div>
    </div>
</body>
</html>
