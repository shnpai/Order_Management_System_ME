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
	<title>Products</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
	<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
		<div class="container-fluid">
			<a class="navbar-brand" href="#">Products</a>
			<div class="d-flex">
				<a class="btn btn-outline-light me-2" href="admin_dashboard.php">POS</a>
				<a class="btn btn-outline-light me-2" href="order_history.php">Order History</a>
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
		<div class="row">
			<div class="col-lg-4">
				<h5>Add Product</h5>
				<form id="productForm" enctype="multipart/form-data">
					<div class="mb-2">
						<label class="form-label">Name</label>
						<input type="text" name="name" class="form-control" required>
					</div>
					<div class="mb-2">
						<label class="form-label">Price</label>
						<input type="number" step="0.01" name="price" class="form-control" required>
					</div>
					<div class="mb-2">
						<label class="form-label">Category</label>
						<select name="category" class="form-select">
							<option value="foods">Foods</option>
							<option value="drinks">Drinks</option>
							<option value="others" selected>Others</option>
						</select>
					</div>
					<div class="mb-3">
						<label class="form-label">Image</label>
						<input type="file" name="image" class="form-control" accept="image/*" required>
					</div>
					<button class="btn btn-primary w-100">Save</button>
				</form>
			</div>
			<div class="col-lg-8">
				<div class="d-flex justify-content-between align-items-center mb-2">
					<h5>Product List</h5>
					<input type="text" id="search" class="form-control w-50" placeholder="Search..." oninput="renderList()">
				</div>
				<div class="table-responsive">
					<table class="table table-striped align-middle">
						<thead><tr><th>Image</th><th>Name</th><th>Category</th><th>Price</th><th>Added By</th><th>Date Added</th><th>Actions</th></tr></thead>
						<tbody id="tbody"></tbody>
					</table>
				</div>
			</div>
		</div>
	</div>

	<script>
		let products = [];
		function load() {
			fetch('api.php?action=list_products')
				.then(r=>r.json())
				.then(d=>{ if(d.success){ products = d.data; renderList(); } else alert('Failed to load'); });
		}
		function renderList(){
			const q = (document.getElementById('search').value||'').toLowerCase();
			const tb = document.getElementById('tbody');
			tb.innerHTML = '';
			products.filter(p=>p.name.toLowerCase().includes(q)).forEach(p=>{
				const tr = document.createElement('tr');
				tr.innerHTML = `<td><img src="${p.image_path}" style="width:64px;height:48px;object-fit:cover;border-radius:4px"></td>
				<td>${p.name}</td>
				<td>${p.category || 'others'}</td>
				<td>₱${Number(p.price).toFixed(2)}</td>
				<td>${p.added_by_username}</td>
				<td>${p.date_added}</td>
				<td>
					<button class="btn btn-sm btn-primary me-1" onclick="editProduct(${p.id})">Edit</button>
					<button class="btn btn-sm btn-danger" onclick="deleteProduct(${p.id})">Delete</button>
				</td>`;
				tb.appendChild(tr);
			});
		}
		document.getElementById('productForm').addEventListener('submit', function(e){
			e.preventDefault();
			const fd = new FormData(e.target);
			fd.append('action','add_product');
			fetch('api.php', { method:'POST', body: fd })
				.then(r=>r.json())
				.then(d=>{ if(d.success){ e.target.reset(); load(); } else alert(d.message||'Failed'); });
		});
		function editProduct(id) {
			const product = products.find(p => p.id === id);
			if (!product) return;

			document.querySelector('input[name="name"]').value = product.name;
			document.querySelector('input[name="price"]').value = product.price;
			document.querySelector('select[name="category"]').value = product.category || 'others';
			document.querySelector('input[name="image"]').required = false;
			
			const form = document.getElementById('productForm');
			form.onsubmit = function(e) {
				e.preventDefault();
				const fd = new FormData(form);
				fd.append('action', 'edit_product');
				fd.append('id', id);

				fetch('api.php', { method: 'POST', body: fd })
					.then(r => r.json())
					.then(d => {
						if (d.success) {
							form.reset();
							form.onsubmit = null;
							document.querySelector('input[name="image"]').required = true;
							load();
						} else {
							alert(d.message || 'Failed to update product');
						}
					});
			};
		}

		function deleteProduct(id) {
			if (!confirm('Are you sure you want to delete this product?')) return;

			const fd = new FormData();
			fd.append('action', 'delete_product');
			fd.append('id', id);

			fetch('api.php', { method: 'POST', body: fd })
				.then(r => r.json())
				.then(d => {
					if (d.success) {
						load();
					} else {
						alert(d.message || 'Failed to delete product');
					}
				});
		}

		load();
	</script>


	<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</body>
</html>
