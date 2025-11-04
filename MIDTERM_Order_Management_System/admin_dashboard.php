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
	<title>POS - Admin</title>
	<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#0f0f0f] text-white font-sans min-h-screen">
	<div class="max-w-7xl mx-auto p-6">
		<div class="flex justify-between items-center mb-4">
			<h1 class="text-2xl font-bold">Moonlight Barcade - POS</h1>
			<div class="flex gap-2">
				<a href="products.php" class="px-3 py-1 rounded bg-[#262626] hover:bg-[#333]">Products</a>
				<a href="order_history.php" class="px-3 py-1 rounded bg-[#262626] hover:bg-[#333]">Order History</a>
				<form method="post" action="api.php">
					<input type="hidden" name="action" value="logout">
					<button class="px-3 py-1 rounded bg-yellow-500 text-black">Logout</button>
				</form>
			</div>
		</div>

		<div class="bg-[#1a1a1a] rounded-2xl shadow-2xl p-6 flex flex-col lg:flex-row gap-6">
			<!-- Menu -->
			<div class="w-full lg:w-4/6">
				<h2 class="text-3xl font-bold mb-4 text-yellow-300">Menu</h2>
				<div class="flex flex-col sm:flex-row justify-between items-center gap-4">
					<input type="text" id="search-input" placeholder="Search item..." class="w-full sm:w-1/2 px-4 py-2 rounded bg-[#262626] border border-[#333] text-white placeholder:text-gray-400" oninput="renderMenu()">
					<div class="flex gap-2 flex-wrap text-sm">
						<button onclick="setCategory('all', this)" class="category-btn bg-[#262626] hover:bg-[#333] hover:text-yellow-400 px-3 py-1 rounded">All</button>
						<button onclick="setCategory('foods', this)" class="category-btn bg-[#262626] hover:bg-[#333] hover:text-yellow-400 px-3 py-1 rounded">Foods</button>
						<button onclick="setCategory('drinks', this)" class="category-btn bg-[#262626] hover:bg-[#333] hover:text-yellow-400 px-3 py-1 rounded">Drinks</button>
						<button onclick="setCategory('others', this)" class="category-btn bg-[#262626] hover:bg-[#333] hover:text-yellow-400 px-3 py-1 rounded">Others</button>
					</div>
				</div>
				<div id="menu-items" class="grid grid-cols-1 sm:grid-cols-3 gap-6 mt-6"></div>
			</div>

			<!-- Order Summary -->
			<div class="w-full lg:w-2/6 bg-[#141414] rounded-xl p-5 shadow-inner">
				<h2 class="text-2xl font-semibold mb-4 text-[#00ffcc]">Order Summary</h2>
				<div id="order-list" class="space-y-2 mb-4 max-h-72 overflow-y-auto"></div>
				<p class="text-lg font-semibold">Total: ₱<span id="total">0</span></p>
				<label for="cash-input" class="block mt-4 text-sm font-medium">Cash Received:</label>
				<input type="number" id="cash-input" class="w-full mt-1 px-3 py-2 bg-[#262626] border border-[#333] rounded text-white" placeholder="Enter cash">
				<button onclick="checkoutOrder()" class="mt-4 w-full bg-[#00ffcc] text-black font-bold py-2 px-4 rounded hover:bg-[#00e6b8]">Place Order</button>
			</div>
		</div>
	</div>

	<script>
		let products = [];
		let filtered = [];
		let activeCategory = 'all';
		let currentOrder = []; // {product_id, qty}

		function loadProducts(){
			fetch('api.php?action=list_products')
				.then(r=>r.json())
				.then(d=>{ if(d.success){ products = d.data || []; filtered = products; renderMenu(); } else alert('Failed to load products'); });
		}

		function setCategory(cat, btn){
			activeCategory = cat;
			document.querySelectorAll('.category-btn').forEach(b => b.classList.remove('bg-[#00ffcc]','text-black'));
			btn.classList.add('bg-[#00ffcc]','text-black');
			renderMenu();
		}

		function renderMenu(){
			const q = (document.getElementById('search-input').value||'').toLowerCase();
			let items = products.filter(p=>p.name.toLowerCase().includes(q));
			if (activeCategory !== 'all') items = items.filter(p => (p.category||'others') === activeCategory);
			const container = document.getElementById('menu-items');
			container.innerHTML = '';
			items.forEach((p, i) => {
				const div = document.createElement('div');
				div.className = 'bg-[#262626] p-4 rounded-xl text-center';
				div.innerHTML = `
					<img src="${p.image_path ? p.image_path : 'https://via.placeholder.com/300x200?text=No+Image'}" class="h-32 w-full object-cover rounded mb-2">
					<h3 class="text-lg font-bold">${escapeHtml(p.name)}</h3>
					<p class="text-gray-400 mb-2">₱${Number(p.price).toFixed(2)}</p>
					<input type="number" min="1" value="1" id="qty-${p.id}" class="w-20 px-2 py-1 mb-2 bg-[#1f1f1f] text-white rounded">
					<button onclick="addToOrder(${p.id})" class="bg-[#00ffcc] text-black px-3 py-1 rounded hover:bg-[#00e6b8]">Add</button>
				`;
				container.appendChild(div);
			});
		}

		function addToOrder(productId){
			const qty = parseInt(document.getElementById(`qty-${productId}`).value || '1');
			if (!qty || qty <= 0) return alert('Enter valid quantity');
			const existing = currentOrder.find(it => it.product_id === productId);
			if (existing) existing.qty += qty; else currentOrder.push({ product_id: productId, qty });
			renderOrder();
		}

		function renderOrder(){
			const list = document.getElementById('order-list');
			list.innerHTML = '';
			let total = 0;
			currentOrder.forEach(it => {
				const p = products.find(pp => Number(pp.id) === Number(it.product_id));
				if (!p) return;
				const sub = Number(p.price) * it.qty;
				total += sub;
				const div = document.createElement('div');
				div.className = 'bg-[#1f1f1f] p-3 rounded flex justify-between';
				div.innerHTML = `<div>${escapeHtml(p.name)} x${it.qty}</div><div>₱${sub.toFixed(2)}</div>`;
				list.appendChild(div);
			});
			document.getElementById('total').textContent = total.toFixed(2);
		}

		function checkoutOrder(){
			if (currentOrder.length === 0) return alert('No items in the order.');
			const total = parseFloat(document.getElementById('total').textContent);
			const cash = parseFloat(document.getElementById('cash-input').value);
			if (!cash || isNaN(cash) || cash < total) return alert(`Insufficient cash. ₱${(total - (cash||0)).toFixed(2)} more needed.`);
			const payload = { action:'place_order', items: currentOrder.map(it => ({ product_id: it.product_id, quantity: it.qty })) };
			fetch('api.php', { method:'POST', headers:{ 'Content-Type':'application/json' }, body: JSON.stringify(payload) })
				.then(r=>r.json())
				.then(d=>{
					if (!d.success) { alert(d.message||'Order failed'); return; }
					const change = cash - total;
					alert(`Order placed. Change: ₱${change.toFixed(2)}`);
					currentOrder = []; document.getElementById('cash-input').value=''; renderOrder();
				});
		}

		function escapeHtml(str){
			return (str || '').replace(/[&<>"]/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[s]||s));
		}

		loadProducts();
	</script>
</body>
