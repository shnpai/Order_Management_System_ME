<?php
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'superadmin') {
	header('Location: index.php');
	exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Superadmin Dashboard</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
	<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
		<div class="container-fluid">
			<a class="navbar-brand" href="#">POS Superadmin</a>
			<div class="d-flex">
				<a class="btn btn-outline-light me-2" href="products.php">Products</a>
				<a class="btn btn-outline-light me-2" href="order_history.php">Order History</a>
				<form method="post" action="api.php" class="m-0">
					<input type="hidden" name="action" value="logout">
					<button class="btn btn-warning">Logout</button>
				</form>
			</div>
		</div>
	</nav>

	<div class="container py-4">
		<h3>Create Admin</h3>
		<form id="createAdminForm" class="row g-3 mb-4">
			<div class="col-md-4">
				<label class="form-label">Username</label>
				<input type="text" class="form-control" name="username" required>
			</div>
			<div class="col-md-4">
				<label class="form-label">Password</label>
				<input type="password" class="form-control" name="password" required>
			</div>
			<div class="col-md-4 align-self-end">
				<button class="btn btn-primary">Create</button>
			</div>
		</form>

		<h3>Admins</h3>
		<table class="table table-striped" id="adminsTable">
			<thead><tr><th>ID</th><th>Username</th><th>Status</th><th>Date Added</th><th>Action</th></tr></thead>
			<tbody></tbody>
		</table>
	</div>

	<script>
		function fetchAdmins() {
			fetch('api.php?action=list_admins')
				.then(r => r.json())
				.then(d => {
					if (!d.success) return alert('Failed to load admins');
					const tbody = document.querySelector('#adminsTable tbody');
					tbody.innerHTML = '';
					d.data.forEach(a => {
						const tr = document.createElement('tr');
						tr.innerHTML = `<td>${a.id}</td><td>${a.username}</td><td>${a.status}</td><td>${a.date_added}</td>
						<td>
							<button class="btn btn-sm ${a.status==='active'?'btn-danger':'btn-success'}" onclick="toggleAdmin(${a.id}, '${a.status==='active'?'suspended':'active'}')">${a.status==='active'?'Suspend':'Activate'}</button>
						</td>`;
						tbody.appendChild(tr);
					});
				});
		}

		function toggleAdmin(id, status) {
			const fd = new FormData();
			fd.append('action','suspend_admin');
			fd.append('admin_id', id);
			fd.append('status', status);
			fetch('api.php', { method:'POST', body: fd })
				.then(r=>r.json())
				.then(d=>{ if(!d.success) alert('Failed'); fetchAdmins(); });
		}

		document.getElementById('createAdminForm').addEventListener('submit', function(e){
			e.preventDefault();
			const fd = new FormData(e.target);
			fd.append('action','add_admin');
			fetch('api.php', { method: 'POST', body: fd })
				.then(r => r.json())
				.then(d => {
					if (d.success) { e.target.reset(); fetchAdmins(); }
					else alert(d.message || 'Failed');
				});
		});

		fetchAdmins();
	</script>
</body>
</html>



