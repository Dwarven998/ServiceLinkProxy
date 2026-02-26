<?php
// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));
?>

<nav id="sidebarMenu" class="dashboard-sidebar">
    <div class="pt-3 pb-5">
        <!-- User Profile Section -->
        <div class="text-center mb-4 p-4 border-bottom border-light">
            <div class="mb-3 position-relative d-inline-block">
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

                if ($profile_picture && file_exists('../' . $profile_picture)): ?>
                    <img src="../<?php echo htmlspecialchars($profile_picture); ?>"
                        alt="Profile" class="rounded-circle shadow-sm"
                        style="width: 70px; height: 70px; object-fit: cover; border: 3px solid #fff;">
                <?php else: ?>
                    <div class="bg-light rounded-circle d-inline-flex align-items-center justify-content-center shadow-sm"
                        style="width: 70px; height: 70px; border: 3px solid #fff;">
                        <i class="fas fa-user-tie fa-2x text-secondary"></i>
                    </div>
                <?php endif; ?>
            </div>
            <h6 class="text-dark fw-bold mb-1"><?php echo htmlspecialchars($_SESSION['user_name']); ?></h6>
            <small class="text-muted fw-medium badge bg-light text-secondary border mt-1 px-2 py-1">Staff</small>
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

            <!-- Tickets -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'tickets.php' || $current_page == 'create.php') ? 'active' : ''; ?>" href="tickets.php">
                    <i class="fas fa-ticket-alt me-2"></i>
                    Tickets
                </a>
            </li>

            <!-- Divider -->
            <hr class="my-3 mx-4 text-secondary opacity-25">

            <!-- My Reports -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'reports.php') ? 'active' : ''; ?>" href="reports.php">
                    <i class="fas fa-chart-bar me-2"></i>
                    My Reports
                </a>
            </li>

            <!-- Divider -->
            <hr class="my-3 mx-4 text-secondary opacity-25">

            <!-- Profile -->
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'profile.php') ? 'active' : ''; ?>" href="profile.php">
                    <i class="fas fa-user-cog me-2"></i>
                    Profile Settings
                </a>
            </li>

            <!-- Divider -->
            <hr class="my-3 mx-4 text-secondary opacity-25">

            <!-- Logout -->
            <li class="nav-item">
                <a class="nav-link text-danger <?php echo ($current_page == 'logout.php') ? 'active' : ''; ?>"
                    href="../logout.php"
                    onclick="return confirm('Are you sure you want to logout?')">
                    <i class="fas fa-sign-out-alt me-2"></i>
                    Logout
                </a>
            </li>
        </ul>

        <!-- Staff Status -->
        <div class="mt-4 p-3 bg-light border border-light rounded-4 mx-3 shadow-sm">
            <h6 class="text-dark fw-bold mb-2 d-flex align-items-center">
                <i class="fas fa-user-tie text-success me-2"></i>
                My Status
            </h6>
            <div class="small text-muted fw-medium lh-lg">
                <?php
                try {
                    // Get staff stats
                    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM tickets WHERE requester_id = ? AND DATE(created_at) = CURDATE()");
                    $stmt->execute([$_SESSION['user_id']]);
                    $today_tickets = $stmt->fetch()['total'];

                    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM tickets WHERE requester_id = ? AND status IN ('new', 'pending', 'assigned', 'in_progress', 'on_hold', 'reopen')");
                    $stmt->execute([$_SESSION['user_id']]);
                    $active_tickets = $stmt->fetch()['total'];

                    echo "<div class='d-flex justify-content-between'><span>Today's Requests:</span> <span class='text-dark fw-bold'>{$today_tickets}</span></div>";
                    echo "<div class='d-flex justify-content-between'><span>Active Tickets:</span> <span class='text-dark fw-bold'>{$active_tickets}</span></div>";
                } catch (PDOException $e) {
                    echo "<span class='text-danger'><i class='fas fa-exclamation-circle me-1'></i> Status unavailable</span>";
                }
                ?>
            </div>
        </div>
    </div>
</nav>

<!-- Mobile Menu Toggle -->
<button class="navbar-toggler d-md-none bg-white border shadow-sm p-2 rounded" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarMenu"
    style="position: fixed; top: 12px; left: 15px; z-index: 1050; border-color: rgba(0,0,0,0.1);">
    <i class="fas fa-bars text-secondary"></i>
</button>

<style>
    /* UI Enhancements for Sidebar Links */
    .sidebar-nav .nav-link {
        color: #6c757d;
        border-radius: 0.5rem;
        margin: 0.25rem 1rem;
        padding: 0.75rem 1rem;
        font-weight: 500;
        transition: all 0.2s ease;
        display: flex;
        align-items: center;
    }

    .sidebar-nav .nav-link i {
        width: 24px;
        text-align: center;
        font-size: 1.1rem;
    }

    .sidebar-nav .nav-link:hover {
        background-color: #f8f9fa;
        color: #5a4ad1;
        /* Primary color to match dashboard */
    }

    .sidebar-nav .nav-link.active {
        background-color: rgba(90, 74, 209, 0.08);
        color: #5a4ad1;
        font-weight: 600;
    }

    .sidebar-nav .nav-link.text-danger:hover {
        background-color: rgba(220, 53, 69, 0.08);
        color: #dc3545 !important;
    }

    /* Force mobile sidebar behavior */
    @media (max-width: 768px) {
        #sidebarMenu {
            position: fixed !important;
            top: 60px !important;
            left: 0 !important;
            width: 280px !important;
            height: calc(100vh - 60px) !important;
            transform: translateX(-100%) !important;
            transition: transform 0.3s ease !important;
            z-index: 1040 !important;
            overflow-y: auto !important;
            display: block !important;
        }

        #sidebarMenu.show {
            transform: translateX(0) !important;
        }

        /* Ensure sidebar doesn't interfere with content on mobile */
        .dashboard-content {
            margin-left: 0 !important;
            width: 100% !important;
        }
    }

    /* Desktop sidebar styles */
    @media (min-width: 769px) {
        #sidebarMenu {
            position: fixed !important;
            top: 70px !important;
            left: 0 !important;
            width: 260px !important;
            height: calc(100vh - 70px) !important;
            transform: translateX(0) !important;
            z-index: 1040 !important;
            overflow-y: auto !important;
            display: block !important;
        }

        .dashboard-content {
            margin-left: 260px !important;
            padding-top: 90px !important;
            padding-left: 30px !important;
            padding-right: 30px !important;
            padding-bottom: 30px !important;
        }
    }

    /* Custom Scrollbar for Sidebar */
    #sidebarMenu::-webkit-scrollbar {
        width: 6px;
    }

    #sidebarMenu::-webkit-scrollbar-track {
        background: transparent;
    }

    #sidebarMenu::-webkit-scrollbar-thumb {
        background: rgba(0, 0, 0, 0.1);
        border-radius: 10px;
    }

    #sidebarMenu::-webkit-scrollbar-thumb:hover {
        background: rgba(0, 0, 0, 0.2);
    }
</style>

<script>
    // Mobile sidebar toggle functionality
    document.addEventListener('DOMContentLoaded', function() {
        const sidebar = document.getElementById('sidebarMenu');

        if (sidebar) {
            // Restore sidebar scroll position (with delay to ensure page is fully loaded)
            setTimeout(function() {
                const savedScrollPosition = localStorage.getItem('sidebarScrollPosition');
                if (savedScrollPosition && !isNaN(savedScrollPosition)) {
                    // Restore scroll position smoothly without animation
                    sidebar.style.scrollBehavior = 'auto';
                    sidebar.scrollTop = parseInt(savedScrollPosition);
                    // Reset scroll behavior after restoration
                    setTimeout(() => {
                        sidebar.style.scrollBehavior = 'smooth';
                    }, 50);
                }
            }, 100);

            // Save sidebar scroll position when scrolling (throttled)
            let scrollTimeout;
            sidebar.addEventListener('scroll', function() {
                clearTimeout(scrollTimeout);
                scrollTimeout = setTimeout(function() {
                    localStorage.setItem('sidebarScrollPosition', sidebar.scrollTop);
                }, 150);
            });

            // Save scroll position when clicking nav links (NO ANIMATIONS)
            const navLinks = sidebar.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    // Only save position for navigation links, not form submissions
                    if (!this.closest('form')) {
                        localStorage.setItem('sidebarScrollPosition', sidebar.scrollTop);
                    }

                    // Close sidebar on mobile after saving position
                    if (window.innerWidth <= 768) {
                        sidebar.classList.remove('show');
                        const overlay = document.querySelector('.sidebar-overlay');
                        if (overlay) overlay.classList.remove('show');
                    }
                });
            });

            // Ensure sidebar starts hidden on mobile
            if (window.innerWidth <= 768) {
                sidebar.classList.remove('show');
            }

            // Create overlay if it doesn't exist
            let overlay = document.querySelector('.sidebar-overlay');
            if (!overlay) {
                overlay = document.createElement('div');
                overlay.className = 'sidebar-overlay';
                document.body.appendChild(overlay);
            }

            // Toggle function for mobile menu
            window.toggleSidebar = function() {
                sidebar.classList.toggle('show');
                overlay.classList.toggle('show');
            };

            // Close sidebar when clicking on overlay
            overlay.addEventListener('click', function() {
                sidebar.classList.remove('show');
                overlay.classList.remove('show');
            });

            // Handle window resize
            window.addEventListener('resize', function() {
                if (window.innerWidth > 768) {
                    sidebar.classList.remove('show');
                    overlay.classList.remove('show');
                }
            });

            // Save scroll position before page unload (only for navigation)
            window.addEventListener('beforeunload', function(e) {
                // Don't save position if it's a form submission
                if (!e.target.activeElement || e.target.activeElement.type !== 'submit') {
                    localStorage.setItem('sidebarScrollPosition', sidebar.scrollTop);
                }
            });
        }

        // Ensure main page can scroll properly
        document.body.style.overflow = 'auto';
        document.documentElement.style.overflow = 'auto';
    });
</script>