<?php
// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));
?>

<nav id="sidebarMenu" class="dashboard-sidebar">
    <div class="pt-3">
        <!-- User Profile Section -->
        <div class="text-center mb-4 p-3">
            <div class="mb-3">
                <?php 
                // Get user profile picture from database
                $profile_picture = null;
                try {
                    $stmt = $pdo->prepare("SELECT profile_picture FROM users WHERE id = ?");
                    $stmt->execute([$_SESSION['user_id']]);
                    $user = $stmt->fetch();
                    $profile_picture = $user['profile_picture'] ?? null;
                } catch (PDOException $e) {
                    // Fallback to session if database fails
                    $profile_picture = $_SESSION['profile_picture'] ?? null;
                }
                
                if ($profile_picture && file_exists('../uploads/profiles/' . $profile_picture)): ?>
                    <img src="../uploads/profiles/<?php echo htmlspecialchars($profile_picture); ?>" 
                         alt="Profile" class="rounded-circle border border-2 border-white" 
                         style="width: 60px; height: 60px; object-fit: cover;">
                <?php else: ?>
                    <div class="bg-white bg-opacity-20 rounded-circle d-inline-flex align-items-center justify-content-center border border-2 border-white" 
                         style="width: 60px; height: 60px;">
                        <i class="fas fa-user-cog fa-2x text-white"></i>
                    </div>
                <?php endif; ?>
            </div>
            <h6 class="text-white mb-1"><?php echo htmlspecialchars($_SESSION['user_name']); ?></h6>
            <small class="text-white-50">Department Admin</small>
        </div>

        <!-- Navigation Menu -->
        <ul class="nav flex-column sidebar-nav">
            <!-- Dashboard -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>" href="dashboard.php">
                    <i class="fas fa-tachometer-alt me-2"></i>
                    Dashboard
                </a>
            </li>

            <!-- Tickets (single link - all statuses on tickets page) -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'tickets.php') ? 'active' : ''; ?>" href="tickets.php">
                    <i class="fas fa-ticket-alt me-2"></i>
                    Tickets
                    <?php
                    try {
                        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM tickets WHERE department_id = ? AND status = 'new'");
                        $stmt->execute([$_SESSION['department_id']]);
                        $new_count = (int)$stmt->fetch()['count'];
                        $stmt = $pdo->prepare("SELECT AVG(TIMESTAMPDIFF(DAY, created_at, resolved_at)) as avg_days FROM tickets WHERE department_id = ? AND resolved_at IS NOT NULL");
                        $stmt->execute([$_SESSION['department_id']]);
                        $row = $stmt->fetch();
                        $avg_days = $row && $row['avg_days'] !== null ? round($row['avg_days']) : null;
                        if ($new_count > 0) echo '<span class="badge bg-info ms-2">' . $new_count . '</span>';
                        if ($avg_days !== null) echo ' <small class="text-white-50 ms-1">(~' . $avg_days . 'd)</small>';
                    } catch (PDOException $e) {}
                    ?>
                </a>
            </li>

            <!-- Divider -->
            <hr class="my-3 text-white-50">

            <!-- Reports -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'reports.php') ? 'active' : ''; ?>" href="reports.php">
                    <i class="fas fa-chart-bar me-2"></i>
                    Reports
                </a>
            </li>

            <!-- Department Management -->
            <li class="nav-item">
                <a class="nav-link" href="staff.php">
                    <i class="fas fa-user-tie me-2"></i>
                    Manage Staff
                </a>
            </li>

            <!-- Profile -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'profile.php') ? 'active' : ''; ?>" href="profile.php">
                    <i class="fas fa-user me-2"></i>
                    Profile
                </a>
            </li>
        </ul>
    </div>
</nav>