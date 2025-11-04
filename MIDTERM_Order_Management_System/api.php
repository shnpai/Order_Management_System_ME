<?php


session_start();

// Basic DB config (adjust if needed)
$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'order_management_system';

function db() {
	global $DB_HOST, $DB_USER, $DB_PASS, $DB_NAME;
	static $conn = null;
	if ($conn === null) {
		$conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
		if ($conn->connect_error) {
			http_response_code(500);
			die(json_encode(['success' => false, 'message' => 'Database connection failed']));
		}
		$conn->set_charset('utf8mb4');
	}
	return $conn;
}

function json_response($data) {
	header('Content-Type: application/json');
	echo json_encode($data);
	exit;
}

function require_login() {
	if (!isset($_SESSION['user_id'])) {
		json_response(['success' => false, 'message' => 'Not authenticated']);
	}
}

function require_role($role) {
	if (!isset($_SESSION['role']) || $_SESSION['role'] !== $role) {
		json_response(['success' => false, 'message' => 'Forbidden: requires ' . $role]);
	}
}

// Helpers
function get_json_body() {
	$input = file_get_contents('php://input');
	if (!$input) return [];
	$parsed = json_decode($input, true);
	return is_array($parsed) ? $parsed : [];
}

function sanitize_filename($name) {
	return preg_replace('/[^A-Za-z0-9_\.\-]/', '_', $name);
}

// Route by action
$method = $_SERVER['REQUEST_METHOD'];
$action = null;

if ($method === 'POST') {
	$ctype = $_SERVER['CONTENT_TYPE'] ?? '';
	if (stripos($ctype, 'application/json') !== false) {
		$body = get_json_body();
		$action = $body['action'] ?? null;
	} else {
		$action = $_POST['action'] ?? null;
	}
} else if ($method === 'GET') {
	$action = $_GET['action'] ?? null;
}

if ($action === null) {
	json_response(['success' => false, 'message' => 'No action']);
}

switch ($action) {
	case 'ping':
		
		$conn = db();
		$res = $conn->query("SELECT COUNT(*) AS cnt FROM users");
		$countRow = $res ? $res->fetch_assoc() : ['cnt' => 0];
		$sa = $conn->prepare("SELECT username, role, password_hash FROM users WHERE username = ? LIMIT 1");
		$sa->bind_param('s', $ucheck);
		$ucheck = 'superadmin';
		$sa->execute();
		$r = $sa->get_result()->fetch_assoc() ?? null;
		$superadmin_ok = false;
		if ($r) {
			$superadmin_ok = hash_equals($r['password_hash'], hash('sha256', 'password'));
		}
		json_response(['success' => true, 'db_connected' => true, 'users_count' => (int)$countRow['cnt'], 'superadmin_exists' => (bool)$r, 'superadmin_password_matches_password_literal' => $superadmin_ok]);
		break;

	case 'login':
		$body = $body ?? get_json_body();
		$username = trim($body['username'] ?? '');
		$password = trim($body['password'] ?? '');
		if ($username === '' || $password === '') {
			json_response(['success' => false, 'message' => 'Missing username/password']);
		}
		$conn = db();
		$stmt = $conn->prepare("SELECT id, username, password_hash, role, status FROM users WHERE username = ? LIMIT 1");
		$stmt->bind_param('s', $username);
		$stmt->execute();
		$res = $stmt->get_result();
		$user = $res->fetch_assoc();
		if (!$user) json_response(['success' => false, 'message' => 'Invalid credentials']);
		if ($user['status'] !== 'active') json_response(['success' => false, 'message' => 'Account is suspended']);
		// Password verification: accept either bcrypt(password_hash) or legacy SHA256 hex stored value.
		$stored = $user['password_hash'];
		$ok = false;

		// bcrypt (password_hash) starts with $2y$ or $2a$
		if (is_string($stored) && (strpos($stored, '$2y$') === 0 || strpos($stored, '$2a$') === 0)) {
			if (password_verify($password, $stored)) $ok = true;
		} elseif (is_string($stored) && preg_match('/^[0-9a-f]{64}$/i', $stored)) {
			// hex SHA256
			if (hash_equals($stored, hash('sha256', $password))) $ok = true;
		} else {
			// fallback: direct comparison (handles plain or other formats) - not recommended for long term
			if (hash_equals((string)$stored, (string)$password)) $ok = true;
		}

		if (!$ok) {
			json_response(['success' => false, 'message' => 'Invalid credentials']);
		}
		$_SESSION['user_id'] = (int)$user['id'];
		$_SESSION['username'] = $user['username'];
		$_SESSION['role'] = $user['role'];
		json_response(['success' => true, 'role' => $user['role']]);
		break;

	case 'logout':
		session_destroy();
		json_response(['success' => true]);
		break;

	case 'add_admin':
		require_login();
		require_role('superadmin');
		$username = trim($_POST['username'] ?? '');
		$password = trim($_POST['password'] ?? '');
		if ($username === '' || $password === '') json_response(['success' => false, 'message' => 'Missing username/password']);
		$conn = db();
		$hash = hash('sha256', $password);
		$stmt = $conn->prepare("INSERT INTO users (username, password_hash, role, status) VALUES (?, ?, 'admin', 'active')");
		$stmt->bind_param('ss', $username, $hash);
		try {
			$stmt->execute();
			json_response(['success' => true]);
		} catch (Exception $e) {
			json_response(['success' => false, 'message' => 'Username already exists']);
		}
		break;

	case 'suspend_admin':
		require_login();
		require_role('superadmin');
		$admin_id = (int)($_POST['admin_id'] ?? 0);
		$status = $_POST['status'] === 'active' ? 'active' : 'suspended';
		if ($admin_id <= 0) json_response(['success' => false, 'message' => 'Invalid admin id']);
		$conn = db();
		$stmt = $conn->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'admin'");
		$stmt->bind_param('si', $status, $admin_id);
		$stmt->execute();
		json_response(['success' => true]);
		break;

	case 'list_admins':
		require_login();
		require_role('superadmin');
		$conn = db();
		$res = $conn->query("SELECT id, username, role, status, date_added FROM users WHERE role = 'admin' ORDER BY date_added DESC");
		$rows = [];
		while ($row = $res->fetch_assoc()) $rows[] = $row;
		json_response(['success' => true, 'data' => $rows]);
		break;

	case 'add_product':
		require_login();
		$name = trim($_POST['name'] ?? '');
		$price = (float)($_POST['price'] ?? 0);
		$category = strtolower(trim($_POST['category'] ?? 'others'));
		$allowedCategories = ['foods','drinks','others'];
		if (!in_array($category, $allowedCategories, true)) { $category = 'others'; }
		if ($name === '' || $price <= 0) json_response(['success' => false, 'message' => 'Invalid product fields']);
		$image_path = null;
		if (!is_dir(__DIR__ . '/uploads')) {
			@mkdir(__DIR__ . '/uploads', 0777, true);
		}
		if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
			$orig = basename($_FILES['image']['name']);
			$ext = pathinfo($orig, PATHINFO_EXTENSION);
			$fname = time() . '_' . sanitize_filename(pathinfo($orig, PATHINFO_FILENAME)) . '.' . $ext;
			$dest = __DIR__ . '/uploads/' . $fname;
			if (!move_uploaded_file($_FILES['image']['tmp_name'], $dest)) {
				json_response(['success' => false, 'message' => 'Image upload failed']);
			}
			$image_path = 'uploads/' . $fname;
		}
		$conn = db();
		$stmt = $conn->prepare("INSERT INTO products (name, price, image_path, category, added_by) VALUES (?, ?, ?, ?, ?)");
		$uid = (int)$_SESSION['user_id'];
		$stmt->bind_param('sdssi', $name, $price, $image_path, $category, $uid);
		$stmt->execute();
		json_response(['success' => true]);
		break;

	case 'list_products':
		require_login();
		$conn = db();
		$res = $conn->query("SELECT p.product_id AS id, p.name, p.price, p.image_path, p.category, p.date_added, u.username AS added_by_username FROM products p JOIN users u ON p.added_by = u.id ORDER BY p.date_added DESC");
		$rows = [];
		while ($row = $res->fetch_assoc()) $rows[] = $row;
		json_response(['success' => true, 'data' => $rows]);
		break;

	case 'edit_product':
		require_login();
		if (!in_array($_SESSION['role'], ['admin', 'superadmin'])) {
			json_response(['success' => false, 'message' => 'Unauthorized']);
		}

		$id = intval($_POST['id'] ?? 0);
		$name = trim($_POST['name'] ?? '');
		$price = floatval($_POST['price'] ?? 0);
		$category = trim($_POST['category'] ?? 'others');

		if ($id <= 0 || $name === '' || $price <= 0) {
			json_response(['success' => false, 'message' => 'Invalid input']);
		}

		$conn = db();
		$stmt = $conn->prepare("UPDATE products SET name = ?, price = ?, category = ? WHERE product_id = ?");
		$stmt->bind_param('sdsi', $name, $price, $category, $id);

		if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
			$file = $_FILES['image'];
			$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
			if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) {
				json_response(['success' => false, 'message' => 'Invalid image format']);
			}
			$filename = uniqid() . '.' . $ext;
			$upload_path = __DIR__ . '/uploads/' . $filename;
			
			if (move_uploaded_file($file['tmp_name'], $upload_path)) {
				$image_path = 'uploads/' . $filename;
				$stmt = $conn->prepare("UPDATE products SET name = ?, price = ?, category = ?, image_path = ? WHERE product_id = ?");
				$stmt->bind_param('sdssi', $name, $price, $category, $image_path, $id);
			}
		}

		if (!$stmt->execute()) {
			json_response(['success' => false, 'message' => 'Failed to update product']);
		}

		json_response(['success' => true]);
		break;

	case 'delete_product':
		require_login();
		if (!in_array($_SESSION['role'], ['admin', 'superadmin'])) {
			json_response(['success' => false, 'message' => 'Unauthorized']);
		}

		$id = intval($_POST['id'] ?? 0);
		if ($id <= 0) {
			json_response(['success' => false, 'message' => 'Invalid product ID']);
		}

		$conn = db();
		// Get the image path before deleting
		$stmt = $conn->prepare("SELECT image_path FROM products WHERE product_id = ?");
		$stmt->bind_param('i', $id);
		$stmt->execute();
		$result = $stmt->get_result();
		$product = $result->fetch_assoc();

		$stmt = $conn->prepare("DELETE FROM products WHERE product_id = ?");
		$stmt->bind_param('i', $id);

		if (!$stmt->execute()) {
			json_response(['success' => false, 'message' => 'Failed to delete product']);
		}

		// Delete the image file if it exists
		if ($product && $product['image_path']) {
			$image_path = __DIR__ . '/' . $product['image_path'];
			if (file_exists($image_path)) {
				unlink($image_path);
			}
		}

		json_response(['success' => true]);
		break;

	case 'place_order':
		require_login();
		$body = get_json_body();
		$items = $body['items'] ?? [];
		if (!is_array($items) || count($items) === 0) json_response(['success' => false, 'message' => 'No items']);
		$conn = db();
		$conn->begin_transaction();
		try {
			$total = 0.0;
			$now = date('Y-m-d H:i:s');
			$uid = (int)$_SESSION['user_id'];
			// Calculate totals and validate products
			$stmtProd = $conn->prepare("SELECT product_id, price FROM products WHERE product_id = ?");
			foreach ($items as $it) {
				$pid = (int)($it['product_id'] ?? 0);
				$qty = (int)($it['quantity'] ?? 0);
				if ($pid <= 0 || $qty <= 0) throw new Exception('Invalid item');
				$stmtProd->bind_param('i', $pid);
				$stmtProd->execute();
				$res = $stmtProd->get_result();
				$prod = $res->fetch_assoc();
				if (!$prod) throw new Exception('Product not found');
				$total += $prod['price'] * $qty;
			}
			// Insert order
			$stmtOrder = $conn->prepare("INSERT INTO orders (cashier_id, total_amount, date_added, status) VALUES (?, ?, ?, 'completed')");
			$stmtOrder->bind_param('ids', $uid, $total, $now);
			$stmtOrder->execute();
			$orderId = $conn->insert_id;
			// Insert items
			$stmtItem = $conn->prepare("INSERT INTO order_items (order_id, product_id, quantity, price, date_added) VALUES (?, ?, ?, ?, ?)");
			foreach ($items as $it) {
				$pid = (int)$it['product_id'];
				$qty = (int)$it['quantity'];
				$stmtProd->bind_param('i', $pid);
				$stmtProd->execute();
				$prod = $stmtProd->get_result()->fetch_assoc();
				$price = (float)$prod['price'];
				$stmtItem->bind_param('iiids', $orderId, $pid, $qty, $price, $now);
				$stmtItem->execute();
			}
			$conn->commit();
			json_response(['success' => true, 'order_id' => $orderId, 'total' => $total]);
		} catch (Exception $e) {
			$conn->rollback();
			json_response(['success' => false, 'message' => 'Order failed']);
		}
		break;

	case 'list_orders':
		require_login();
		$date_start = $_GET['date_start'] ?? null;
		$date_end = $_GET['date_end'] ?? null;
		$conn = db();
		$where = [];
		$params = [];
		$types = '';
		if ($date_start) { $where[] = 'o.date_added >= ?'; $types .= 's'; $params[] = $date_start . ' 00:00:00'; }
		if ($date_end) { $where[] = 'o.date_added <= ?'; $types .= 's'; $params[] = $date_end . ' 23:59:59'; }
		$sql = "SELECT o.order_id AS id, o.total_amount, o.date_added, u.username FROM orders o JOIN users u ON o.cashier_id = u.id";
		if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
		$sql .= ' ORDER BY o.date_added DESC';
		if ($where) {
			$stmt = $conn->prepare($sql);
			$stmt->bind_param($types, ...$params);
			$stmt->execute();
			$res = $stmt->get_result();
		} else {
			$res = $conn->query($sql);
		}
		$rows = [];
		$total = 0.0;
		while ($row = $res->fetch_assoc()) {
			$rows[] = $row;
			$total += (float)$row['total_amount'];
		}
		json_response(['success' => true, 'data' => $rows, 'total' => $total]);
		break;

	case 'export_orders_print':
		require_login();
		$date_start = $_GET['date_start'] ?? '';
		$date_end = $_GET['date_end'] ?? '';
		// Reuse list_orders logic
		$_GET['action'] = 'list_orders';
		ob_start();
		// Inline generate HTML for printing
		$conn = db();
		$where = [];$params=[];$types='';
		if ($date_start) { $where[] = 'o.date_added >= ?'; $types .= 's'; $params[] = $date_start . ' 00:00:00'; }
		if ($date_end) { $where[] = 'o.date_added <= ?'; $types .= 's'; $params[] = $date_end . ' 23:59:59'; }
		$sql = "SELECT o.order_id AS id, o.total_amount, o.date_added, u.username FROM orders o JOIN users u ON o.cashier_id = u.id";
		if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
		$sql .= ' ORDER BY o.date_added DESC';
		if ($where) { $stmt=$conn->prepare($sql); $stmt->bind_param($types, ...$params); $stmt->execute(); $res=$stmt->get_result(); } else { $res=$conn->query($sql); }
		$rows = [];$total=0.0;while ($row=$res->fetch_assoc()){ $rows[]=$row; $total += (float)$row['total_amount']; }
		header('Content-Type: text/html; charset=utf-8');
		echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Orders Report</title>';
		echo '<style>body{font-family:Arial} table{width:100%;border-collapse:collapse} th,td{border:1px solid #ccc;padding:8px;text-align:left} tfoot td{font-weight:bold}</style>';
		echo '</head><body>';
		echo '<h2>Order Transactions Report</h2>';
		if ($date_start || $date_end) {
			echo '<p>Date filter: ' . htmlspecialchars($date_start ?: 'Any') . ' to ' . htmlspecialchars($date_end ?: 'Any') . '</p>';
		}
		echo '<table><thead><tr><th>ID</th><th>Cashier</th><th>Total (PHP)</th><th>Date Added</th></tr></thead><tbody>';
		foreach ($rows as $r) {
			echo '<tr><td>' . (int)$r['id'] . '</td><td>' . htmlspecialchars($r['username']) . '</td><td>' . number_format((float)$r['total_amount'], 2) . '</td><td>' . htmlspecialchars($r['date_added']) . '</td></tr>';
		}
		echo '</tbody><tfoot><tr><td colspan="2">TOTAL</td><td colspan="2">PHP ' . number_format($total, 2) . '</td></tr></tfoot></table>';
		echo '<script>window.print()</script>';
	echo '</body></html>';
	exit;

	default:
			json_response(['success' => false, 'message' => 'Unknown action']);
	}
