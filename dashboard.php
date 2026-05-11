<?php
session_start();
require_once 'db_connect.php';

/* =========================================================
   CHECK LOGIN
========================================================= */

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

/* =========================================================
   USER SESSION
========================================================= */

$username = $_SESSION['username'];
$role = $_SESSION['role'];
$current_user_id = $_SESSION['user_id']; // Kinuha ang ID mula sa session

$page = $_GET['page'] ?? 'overview';

/* =========================================================
   ROLE PERMISSIONS (Inayos base sa iyong checklist)
========================================================= */

$permissions = [

    'Super Admin' => [
        'overview',
        'manage_admins',      // Add Admin
        'archive_admins',     // Remove (Archived) Admin
        'reset_admin_password' // Reset Admin Password
    ],

    'Admin' => [
        'overview',
        'add_item',           // Add Item
        'update_item',        // Update Item
        'inventory',          // View Item
        'archive_item',       // Archived Item (Action page)
        'restore_items',      // Restore Archived Items
        'manage_users',       // Add User
        'archive_users',      // Remove (Archived) User (Page to list users for archiving)
        'reset_user_password', // Reset User Password
        'approve_items'       // Approve Added Item
    ],

    'Regular' => [
        'overview',
        'inventory',          // View Item
        'search_item',        // Search Item
        'add_item'            // Add Item (Only approved by admin)
    ]
];

/* =========================================================
   PAGE SECURITY
========================================================= */

if (!in_array($page, $permissions[$role])) {
    $page = 'overview';
}

/* =========================================================
   COUNTS
========================================================= */

$total_items = $pdo->query("SELECT COUNT(*) FROM items WHERE status='Active'")->fetchColumn();

$pending_items = $pdo->query("SELECT COUNT(*) FROM items WHERE is_approved=0 AND status='Active'")->fetchColumn();

$total_users = $pdo->query("SELECT COUNT(*) FROM users WHERE status='Active'")->fetchColumn();

/* =========================================================
   ADD ITEM
========================================================= */

if(isset($_POST['add_item'])){

    $item_name = trim($_POST['item_name']);
    $description = trim($_POST['description']);
    $quantity = (int)$_POST['quantity'];

    $approved = ($role == 'Regular') ? 0 : 1;

    try {
        $stmt = $pdo->prepare("
            INSERT INTO items 
            (hashed_id, item_name, description, quantity, is_approved, status, added_by) 
            VALUES 
            (?,?,?,?,?,'Active',?)
        ");

        $stmt->execute([
            bin2hex(random_bytes(10)),
            $item_name,
            $description,
            $quantity,
            $approved,
            $current_user_id
        ]);

        $success = ($role == 'Regular') 
            ? "Item submitted for approval." 
            : "Item added successfully.";
            
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            $error = "Error: Invalid User ID. Please re-login.";
        } else {
            $error = "Database Error: " . $e->getMessage();
        }
    }
}

/* =========================================================
   ADD ADMIN / USER (NEW FEATURE)
========================================================= */

if(isset($_POST['add_account'])){
    $new_u = trim($_POST['new_username']);
    $new_p = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
    $new_r = $_POST['target_role'];

    $stmt = $pdo->prepare("INSERT INTO users (username, password, role, status) VALUES (?,?,?, 'Active')");
    $stmt->execute([$new_u, $new_p, $new_r]);
    $success = "Account created successfully.";
}

/* =========================================================
   ARCHIVE ADMIN / USER (NEW FEATURE)
========================================================= */

if(isset($_GET['archive_acc'])){
    $acc_id = $_GET['archive_acc'];
    $stmt = $pdo->prepare("UPDATE users SET status='Archived' WHERE id=?");
    $stmt->execute([$acc_id]);
    $success = "Account archived.";
}

/* =========================================================
   RESET PASSWORD (NEW FEATURE)
========================================================= */

if(isset($_POST['reset_password_now'])){
    $acc_id = $_POST['acc_id'];
    $new_p = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE users SET password=? WHERE id=?");
    $stmt->execute([$new_p, $acc_id]);
    $success = "Password updated successfully.";
}

/* =========================================================
   APPROVE ITEM
========================================================= */

if(isset($_GET['approve'])){

    $id = $_GET['approve'];

    $stmt = $pdo->prepare("
        UPDATE items 
        SET is_approved = 1 
        WHERE id = ?
    ");

    $stmt->execute([$id]);

    header("Location: dashboard.php?page=approve_items");
    exit();
}

/* =========================================================
   ARCHIVE ITEM
========================================================= */

if(isset($_GET['archive'])){

    $id = $_GET['archive'];

    $stmt = $pdo->prepare("
        UPDATE items 
        SET status='Archived' 
        WHERE id=?
    ");

    $stmt->execute([$id]);

    header("Location: dashboard.php?page=inventory");
    exit();
}

/* =========================================================
   RESTORE ITEM
========================================================= */

if(isset($_GET['restore'])){

    $id = $_GET['restore'];

    $stmt = $pdo->prepare("
        UPDATE items 
        SET status='Active' 
        WHERE id=?
    ");

    $stmt->execute([$id]);

    header("Location: dashboard.php?page=restore_items");
    exit();
}

/* =========================================================
   UPDATE ITEM
========================================================= */

if(isset($_POST['update_item'])){

    $id = $_POST['item_id'];

    $item_name = trim($_POST['item_name']);
    $description = trim($_POST['description']);
    $quantity = $_POST['quantity'];

    $stmt = $pdo->prepare("
        UPDATE items 
        SET item_name=?, 
            description=?, 
            quantity=? 
        WHERE id=?
    ");

    $stmt->execute([
        $item_name,
        $description,
        $quantity,
        $id
    ]);

    $success = "Item updated successfully.";
}

/* =========================================================
   SEARCH
========================================================= */

$search = $_GET['search'] ?? '';

/* =========================================================
   FETCH ITEMS
========================================================= */

if($role == 'Regular'){

    $stmt = $pdo->prepare("
        SELECT * FROM items 
        WHERE status='Active' 
        AND is_approved=1 
        AND item_name LIKE ? 
        ORDER BY id DESC
    ");

}else{

    $stmt = $pdo->prepare("
        SELECT * FROM items 
        WHERE status='Active' 
        AND item_name LIKE ? 
        ORDER BY id DESC
    ");
}

$stmt->execute(["%$search%"]);

$items = $stmt->fetchAll();

/* =========================================================
   ARCHIVED ITEMS
========================================================= */

$archived = $pdo->query("
    SELECT * FROM items 
    WHERE status='Archived' 
    ORDER BY id DESC
")->fetchAll();

/* =========================================================
   PENDING ITEMS
========================================================= */

$pending = $pdo->query("
    SELECT * FROM items 
    WHERE is_approved=0 
    AND status='Active' 
    ORDER BY id DESC
")->fetchAll();

/* =========================================================
   FETCH ADMINS & USERS (For Management)
========================================================= */

$all_admins = $pdo->query("SELECT * FROM users WHERE role='Admin' AND status='Active'")->fetchAll();
$all_regulars = $pdo->query("SELECT * FROM users WHERE role='Regular' AND status='Active'")->fetchAll();

function active($p,$current){
    return $p == $current ? 'active' : '';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Inventory Dashboard</title>

<link rel="stylesheet" href="style.css">

<link rel="stylesheet" 
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    /* Styling para sa mga Inputs */
    input[type="text"], 
    input[type="number"], 
    input[type="password"],
    select,
    textarea {
        background: #1e2235;
        border: 1px solid #3d4465;
        color: white;
        padding: 12px;
        border-radius: 8px;
        width: 100%;
        box-sizing: border-box;
        margin-top: 5px;
        transition: 0.3s;
    }

    input:focus, textarea:focus, select:focus {
        outline: none;
        border-color: #6c5ce7;
        box-shadow: 0 0 5px rgba(108, 92, 231, 0.5);
    }

    /* Styling para sa Buttons */
    button, .btn-action {
        cursor: pointer;
        border-radius: 6px;
        padding: 10px 20px;
        font-weight: 600;
        transition: 0.3s;
        border: none;
        display: inline-block;
        text-decoration: none;
        text-align: center;
    }

    button[name="add_item"], button[name="update_item"], button[name="add_account"], button[name="reset_password_now"] {
        background: #6c5ce7;
        color: white;
        margin-top: 15px;
    }

    button[name="add_item"]:hover, button[name="update_item"]:hover {
        background: #5849c4;
    }

    .btn-danger { background: #e74c3c; color: white; }
    .btn-danger:hover { background: #c0392b; }

    .btn-success { background: #2ecc71; color: white; }
    .btn-success:hover { background: #27ae60; }

    .btn-warning { background: #f39c12; color: white; }
    .btn-warning:hover { background: #d35400; }

    /* Table adjustments */
    table input {
        padding: 8px !important;
        margin-top: 0 !important;
    }
</style>
</head>

<body class="dashboard-page">

<div class="dashboard-container">

<div class="sidebar">

    <h2>Inventory System</h2>

    <ul>

        <li>
            <a href="dashboard.php?page=overview" 
            class="<?php echo active($page,'overview'); ?>">
                <i class="fas fa-chart-line"></i>
                Dashboard
            </a>
        </li>

        <?php if($role == 'Super Admin'): ?>
        <li>
            <a href="dashboard.php?page=manage_admins" 
            class="<?php echo active($page,'manage_admins'); ?>">
                <i class="fas fa-user-shield"></i>
                Add Admin
            </a>
        </li>

        <li>
            <a href="dashboard.php?page=archive_admins" 
            class="<?php echo active($page,'archive_admins'); ?>">
                <i class="fas fa-user-slash"></i>
                Archive Admin
            </a>
        </li>

        <li>
            <a href="dashboard.php?page=reset_admin_password" 
            class="<?php echo active($page,'reset_admin_password'); ?>">
                <i class="fas fa-lock"></i>
                Reset Admin Password
            </a>
        </li>
        <?php endif; ?>

        <?php if($role == 'Admin'): ?>
        <li>
            <a href="dashboard.php?page=add_item" 
            class="<?php echo active($page,'add_item'); ?>">
                <i class="fas fa-plus-circle"></i>
                Add Item
            </a>
        </li>

        <li>
            <a href="dashboard.php?page=update_item" 
            class="<?php echo active($page,'update_item'); ?>">
                <i class="fas fa-pen"></i>
                Update Item
            </a>
        </li>

        <li>
            <a href="dashboard.php?page=inventory" 
            class="<?php echo active($page,'inventory'); ?>">
                <i class="fas fa-box"></i>
                View Item
            </a>
        </li>

        <li>
            <a href="dashboard.php?page=restore_items" 
            class="<?php echo active($page,'restore_items'); ?>">
                <i class="fas fa-trash-arrow-up"></i>
                Restore Items
            </a>
        </li>

        <li>
            <a href="dashboard.php?page=manage_users" 
            class="<?php echo active($page,'manage_users'); ?>">
                <i class="fas fa-users"></i>
                Add User
            </a>
        </li>

        <li>
            <a href="dashboard.php?page=archive_users" 
            class="<?php echo active($page,'archive_users'); ?>">
                <i class="fas fa-user-minus"></i>
                Archive User
            </a>
        </li>

        <li>
            <a href="dashboard.php?page=reset_user_password" 
            class="<?php echo active($page,'reset_user_password'); ?>">
                <i class="fas fa-key"></i>
                Reset User Password
            </a>
        </li>

        <li>
            <a href="dashboard.php?page=approve_items" 
            class="<?php echo active($page,'approve_items'); ?>">
                <i class="fas fa-check-circle"></i>
                Approve Added Item
            </a>
        </li>
        <?php endif; ?>

        <?php if($role == 'Regular'): ?>
        <li>
            <a href="dashboard.php?page=inventory" 
            class="<?php echo active($page,'inventory'); ?>">
                <i class="fas fa-box"></i>
                View Item
            </a>
        </li>

        <li>
            <a href="dashboard.php?page=search_item" 
            class="<?php echo active($page,'search_item'); ?>">
                <i class="fas fa-search"></i>
                Search Item
            </a>
        </li>

        <li>
            <a href="dashboard.php?page=add_item" 
            class="<?php echo active($page,'add_item'); ?>">
                <i class="fas fa-plus-circle"></i>
                Add Item
            </a>
        </li>
        <?php endif; ?>

        <li>
            <a href="logout.php" class="logout-btn">
                <i class="fas fa-right-from-bracket"></i>
                Logout
            </a>
        </li>

    </ul>

</div>

<div class="main-content">

    <div class="topbar">

        <h1>Welcome, <?php echo htmlspecialchars($username); ?></h1>

        <p>
            Logged in as: 
            <strong><?php echo $role; ?></strong>
        </p>

    </div>

    <?php if(isset($success)): ?>
        <div class="message success" style="background: #d4edda; color: #155724; padding: 10px; border-radius: 5px; margin-bottom: 20px;">
            <?php echo $success; ?>
        </div>
    <?php endif; ?>

    <?php if(isset($error)): ?>
        <div class="message danger" style="background: #f8d7da; color: #721c24; padding: 10px; border-radius: 5px; margin-bottom: 20px;">
            <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <?php if($page == 'overview'): ?>

    <div class="cards">

        <div class="card">
            <h3>Total Items</h3>
            <p><?php echo $total_items; ?></p>
        </div>

        <div class="card">
            <h3>Pending Items</h3>
            <p><?php echo $pending_items; ?></p>
        </div>

        <div class="card">
            <h3>Total Users</h3>
            <p><?php echo $total_users; ?></p>
        </div>

    </div>

    <?php endif; ?>

    <?php if($page == 'search_item'): ?>
    <div class="content-box">
        <h2>Search Item</h2>
        <form method="GET">
            <input type="hidden" name="page" value="search_item">
            <div style="display: flex; gap: 10px;">
                <input type="text" name="search" placeholder="Search by name..." value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit" style="margin-top: 5px;">Search</button>
            </div>
        </form>

        <table style="margin-top: 20px;">
            <tr>
                <th>Item Name</th>
                <th>Description</th>
                <th>Quantity</th>
            </tr>
            <?php foreach($items as $row): ?>
            <tr>
                <td><?php echo htmlspecialchars($row['item_name']); ?></td>
                <td><?php echo htmlspecialchars($row['description']); ?></td>
                <td><?php echo $row['quantity']; ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>

    <?php if($page == 'inventory'): ?>

    <div class="content-box">

        <h2>Inventory List</h2>

        <table>

            <tr>
                <th>Item Name</th>
                <th>Description</th>
                <th>Quantity</th>
                <th>Status</th>

                <?php if($role == 'Admin'): ?>
                <th>Action</th>
                <?php endif; ?>
            </tr>

            <?php foreach($items as $row): ?>

            <tr>

                <td><?php echo htmlspecialchars($row['item_name']); ?></td>

                <td><?php echo htmlspecialchars($row['description']); ?></td>

                <td><?php echo $row['quantity']; ?></td>

                <td>

                    <?php if($row['is_approved'] == 1): ?>

                        <span class="badge-approved" style="color: #2ecc71;">
                            Approved
                        </span>

                    <?php else: ?>

                        <span class="badge-pending" style="color: #f39c12;">
                            Pending
                        </span>

                    <?php endif; ?>

                </td>

                <?php if($role == 'Admin'): ?>

                <td>

                    <a href="?archive=<?php echo $row['id']; ?>" 
                    class="btn-action btn-danger" onclick="return confirm('Sigurado ka ba na gusto mong i-archive ito?')">
                        Archive
                    </a>

                </td>

                <?php endif; ?>

            </tr>

            <?php endforeach; ?>

        </table>

    </div>

    <?php endif; ?>

    <?php if($page == 'add_item'): ?>

    <div class="content-box">

        <h2>Add Item</h2>

        <form method="POST">

            <div class="input-group">
                <label>Item Name</label>

                <input type="text" 
                name="item_name" 
                placeholder="Enter item name"
                required>
            </div>

            <div class="input-group">
                <label>Description</label>

                <textarea 
                name="description" 
                placeholder="Enter item description"
                rows="4"
                required></textarea>
            </div>

            <div class="input-group">
                <label>Quantity</label>

                <input type="number" 
                name="quantity" 
                placeholder="0"
                required>
            </div>

            <button type="submit" 
            name="add_item">
                <i class="fas fa-save"></i> Add Item
            </button>

        </form>

    </div>

    <?php endif; ?>

    <?php if($page == 'update_item'): ?>

    <div class="content-box">

        <h2>Update Items</h2>

        <table>

            <tr>
                <th>Item</th>
                <th>Description</th>
                <th>Quantity</th>
                <th>Save</th>
            </tr>

            <?php foreach($items as $row): ?>

            <tr>

                <form method="POST">

                <td>

                    <input type="hidden" 
                    name="item_id" 
                    value="<?php echo $row['id']; ?>">

                    <input type="text" 
                    name="item_name" 
                    value="<?php echo htmlspecialchars($row['item_name']); ?>">

                </td>

                <td>

                    <input type="text" 
                    name="description" 
                    value="<?php echo htmlspecialchars($row['description']); ?>">

                </td>

                <td>

                    <input type="number" 
                    name="quantity" 
                    value="<?php echo $row['quantity']; ?>">

                </td>

                <td>

                    <button type="submit" 
                    name="update_item">
                        Save
                    </button>

                </td>

                </form>

            </tr>

            <?php endforeach; ?>

        </table>

    </div>

    <?php endif; ?>

    <?php if($page == 'approve_items'): ?>

    <div class="content-box">

        <h2>Pending Items</h2>

        <table>

            <tr>
                <th>Item</th>
                <th>Description</th>
                <th>Quantity</th>
                <th>Approve</th>
            </tr>

            <?php foreach($pending as $row): ?>

            <tr>

                <td><?php echo $row['item_name']; ?></td>

                <td><?php echo $row['description']; ?></td>

                <td><?php echo $row['quantity']; ?></td>

                <td>

                    <a href="?approve=<?php echo $row['id']; ?>" 
                    class="btn-action btn-success">
                        Approve
                    </a>

                </td>

            </tr>

            <?php endforeach; ?>

        </table>

    </div>

    <?php endif; ?>

    <?php if($page == 'restore_items'): ?>

    <div class="content-box">

        <h2>Archived Items</h2>

        <table>

            <tr>
                <th>Item</th>
                <th>Description</th>
                <th>Restore</th>
            </tr>

            <?php foreach($archived as $row): ?>

            <tr>

                <td><?php echo $row['item_name']; ?></td>

                <td><?php echo $row['description']; ?></td>

                <td>

                    <a href="?restore=<?php echo $row['id']; ?>" 
                    class="btn-action btn-warning">
                        Restore
                    </a>

                </td>

            </tr>

            <?php endforeach; ?>

        </table>

    </div>

    <?php endif; ?>

    <?php if($page == 'manage_admins'): ?>
    <div class="content-box">
        <h2>Add New Admin</h2>
        <form method="POST">
            <input type="hidden" name="target_role" value="Admin">
            <input type="text" name="new_username" placeholder="Admin Username" required>
            <input type="password" name="new_password" placeholder="Admin Password" required>
            <button type="submit" name="add_account">Add Admin</button>
        </form>
    </div>
    <?php endif; ?>

    <?php if($page == 'archive_admins' || $page == 'archive_users'): ?>
    <div class="content-box">
        <h2>Archive <?php echo ($page == 'archive_admins') ? 'Admins' : 'Users'; ?></h2>
        <table>
            <tr><th>Username</th><th>Action</th></tr>
            <?php 
            $list = ($page == 'archive_admins') ? $all_admins : $all_regulars;
            foreach($list as $acc): 
            ?>
            <tr>
                <td><?php echo $acc['username']; ?></td>
                <td><a href="?archive_acc=<?php echo $acc['id']; ?>" class="btn-action btn-danger" onclick="return confirm('Sigurado ka ba?')">Archive</a></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>

    <?php if($page == 'manage_users'): ?>
    <div class="content-box">
        <h2>Add New Regular User</h2>
        <form method="POST">
            <input type="hidden" name="target_role" value="Regular">
            <input type="text" name="new_username" placeholder="User Username" required>
            <input type="password" name="new_password" placeholder="User Password" required>
            <button type="submit" name="add_account">Add User</button>
        </form>
    </div>
    <?php endif; ?>

    <?php if($page == 'reset_admin_password' || $page == 'reset_user_password'): ?>
    <div class="content-box">
        <h2>Reset Password</h2>
        <form method="POST">
            <select name="acc_id" required>
                <option value="">Select Account</option>
                <?php 
                $list = ($page == 'reset_admin_password') ? $all_admins : $all_regulars;
                foreach($list as $acc) echo "<option value='{$acc['id']}'>{$acc['username']}</option>";
                ?>
            </select>
            <input type="password" name="new_password" placeholder="New Password" required>
            <button type="submit" name="reset_password_now">Reset Password</button>
        </form>
    </div>
    <?php endif; ?>

</div>
</div>
</body>
</html>