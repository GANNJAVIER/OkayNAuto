<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>OkayNAuto | Sign in</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <link rel="icon" type="image/png" href="LOGO.png">
    <link rel="apple-touch-icon" href="LOGO.png">
</head>

<body>
    <main class="container-fluid p-0">
        <div class="row g-0 min-vh-100">

            <aside class="col-md-5 brand d-flex flex-row flex-md-column justify-content-between align-items-center align-items-md-start p-3 p-md-5">
                <img src="LOGO.png" alt="OkayNAuto" class="brand-logo">
                <div class="brand-copy d-none d-md-block">
                    <h1>Auto Supply &amp; General Merchandise</h1>
                    <p>Management System</p>
                </div>
                <span class="status"><span class="dot"></span>Main Branch</span>
            </aside>

            <section class="col-md-7 d-flex flex-column align-items-center justify-content-center px-4 py-5">
                <form class="login w-100 my-auto" action="/login" method="POST">
                    <h2 class="fw-bold mb-2">Sign in</h2>
                    <p class="text-secondary mb-4">Welcome back. Enter your account details to continue.</p>

                    <div class="mb-3">
                        <label for="username" class="form-label">Username</label>
                        <input id="username" name="username" type="text" class="form-control"
                            autocomplete="username" autofocus required>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <input id="password" name="password" type="password" class="form-control"
                                autocomplete="current-password" required>
                            <button type="button" class="btn toggle" aria-label="Show password">Show</button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Sign in</button>
                </form>

                <footer class="foot">© <?= date('Y') ?> Syncret</footer>
            </section>

        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const toggle = document.querySelector('.toggle');
        const pwd = document.getElementById('password');
        toggle.addEventListener('click', () => {
            const show = pwd.type === 'password';
            pwd.type = show ? 'text' : 'password';
            toggle.textContent = show ? 'Hide' : 'Show';
            toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    </script>
</body>

</html>