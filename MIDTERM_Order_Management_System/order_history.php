<?php
session_start();
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['admin','superadmin'])) {
	header('Location: index.php');
	exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Order History</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
	<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
		<div class="container-fluid">
			<a class="navbar-brand" href="#">Order History</a>
			<div class="d-flex">
				<a class="btn btn-outline-light me-2" href="admin_dashboard.php">POS</a>
				<a class="btn btn-outline-light me-2" href="products.php">Products</a>
				<?php if (($_SESSION['role'] ?? '') === 'superadmin'): ?>
				<a class="btn btn-outline-warning me-2" href="superadmin_dashboard.php">Superadmin</a>
				<?php endif; ?>
				<form method="post" action="api.php" class="m-0">
					<input type="hidden" name="action" value="logout">
					<button class="btn btn-warning">Logout</button>
				</form>
			</div>
		</div>
	</nav>

	<div class="container py-4">
		<div class="row g-3 align-items-end mb-3">
			<div class="col-auto">
				<label class="form-label">Date start</label>
				<input type="date" id="date_start" class="form-control">
			</div>
			<div class="col-auto">
				<label class="form-label">Date end</label>
				<input type="date" id="date_end" class="form-control">
			</div>
			<div class="col-auto">
				<button class="btn btn-primary" onclick="load()">Filter</button>
				<button class="btn btn-outline-secondary" onclick="clearFilters()">Clear</button>
				<button class="btn btn-success" onclick="printReport()">Print</button>
			</div>
		</div>

		<div class="table-responsive">
			<table class="table table-striped align-middle">
				<thead><tr><th>ID</th><th>Cashier</th><th>Total (PHP)</th><th>Date Added</th></tr></thead>
				<tbody id="tbody"></tbody>
				<tfoot>
					<tr><td colspan="2" class="fw-bold">TOTAL</td><td colspan="2" id="total" class="fw-bold">₱0.00</td></tr>
				</tfoot>
			</table>
		</div>
	</div>

	<script>
		function qs() {
			const p = new URLSearchParams();
			const ds = document.getElementById('date_start').value;
			const de = document.getElementById('date_end').value;
			if (ds) p.append('date_start', ds);
			if (de) p.append('date_end', de);
			return p.toString();
		}
		function load() {
			const q = qs();
			fetch('api.php?action=list_orders' + (q ? '&' + q : ''))
				.then(r=>r.json())
				.then(d=>{
					if(!d.success) { alert('Failed'); return; }
					const tb = document.getElementById('tbody');
					tb.innerHTML = '';
					(d.data||[]).forEach(o=>{
						const tr = document.createElement('tr');
						tr.innerHTML = `<td>${o.id}</td><td>${o.username}</td><td>₱${Number(o.total_amount).toFixed(2)}</td><td>${o.date_added}</td>`;
						tb.appendChild(tr);
					});
					document.getElementById('total').textContent = '₱' + Number(d.total||0).toFixed(2);
				});
		}
		function clearFilters(){
			document.getElementById('date_start').value = '';
			document.getElementById('date_end').value = '';
			load();
		}
		function printReport(){
			const q = qs();
			const url = 'api.php?action=export_orders_print' + (q ? '&' + q : '');
			window.open(url, '_blank');
		}
		load();
	</script>
</body>
</html>
