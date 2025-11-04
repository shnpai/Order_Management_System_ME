<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - Order Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        body { background:#f4f6f9; min-height:100vh; display:flex; align-items:center; justify-content:center; }
        .card-login{ width:360px; }
    </style>
</head>
<body>
    <div class="card card-login shadow-sm">
        <div class="card-body">
            <h4 class="card-title mb-3 text-center">Order Management System MOONLIGHT BARCADE</h4>
            <form id="loginForm" novalidate>
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input id="username" name="username" class="form-control" autocomplete="username" required>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input id="password" name="password" type="password" class="form-control" autocomplete="current-password" required>
                </div>
                <div class="d-grid">
                    <button id="btnLogin" type="submit" class="btn btn-primary">Login</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const form = document.getElementById('loginForm');
        const btn = document.getElementById('btnLogin');

        function showError(title, msg){
            Swal.fire({ icon: 'error', title: title || 'Error', text: msg || '' });
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const username = document.getElementById('username').value.trim();
            const password = document.getElementById('password').value;

            if (!username || !password) {
                showError('Missing fields', 'Please enter both username and password.');
                return;
            }

            btn.disabled = true;
            const originalText = btn.innerHTML;
            btn.innerHTML = 'Signing in...';

            try {
                const res = await fetch('api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'login', username, password })
                });

         
                if (!res.ok) {
                    const body = await res.text();
                    throw new Error(body || `Server returned ${res.status}`);
                }

                const ct = res.headers.get('content-type') || '';
                if (!ct.includes('application/json')) {
                    const text = await res.text();
                    throw new Error(text || 'Invalid server response');
                }

                const data = await res.json();
                if (data.success) {
                    await Swal.fire({ icon: 'success', title: 'Login successful', showConfirmButton:false, timer:900 });
                    // Redirect based on role returned by API
                    if (data.role === 'admin') window.location.href = 'admin_dashboard.php';
                    else if (data.role === 'superadmin') window.location.href = 'superadmin_dashboard.php';
                    else window.location.href = 'products.php';
                } else {
                    showError('Login failed', data.message || 'Invalid credentials');
                }
            } catch (err) {
                console.error(err);
                showError('Server error', err.message || 'Unable to contact server.');
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        });
    </script>

</body>
</html>
