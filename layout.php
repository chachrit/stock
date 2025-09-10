<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title . ' - ' : ''; ?>ระบบจัดการทรัพสินไอที</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        'thai': ['Prompt', 'sans-serif']
                    },
                    colors: {
                        primary: {
                            50: '#f0f9ff',
                            100: '#e0f2fe',
                            500: '#0ea5e9',
                            600: '#0284c7',
                            700: '#0369a1'
                        }
                    }
                }
            }
        }
    </script>
    <style>
        body { 
            font-family: 'Prompt', sans-serif; 
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
        }
        .glass-effect {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .nav-glass {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(226, 232, 240, 0.5);
        }
    </style>
</head>
<body class="min-h-screen">
    <!-- Navigation -->
    <nav class="nav-glass sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16">
                <div class="flex">
                    <div class="flex-shrink-0 flex items-center">
                        <div class="w-10 h-10 bg-gradient-to-br from-primary-500 to-primary-700 rounded-xl flex items-center justify-center mr-3 shadow-lg">
                            <i class="fas fa-laptop text-white text-lg"></i>
                        </div>
                        <span class="text-xl font-bold bg-gradient-to-r from-gray-900 to-gray-700 bg-clip-text text-transparent">ระบบจัดการทรัพสินไอที</span>
                    </div>
                    <div class="hidden sm:ml-8 sm:flex sm:space-x-1">
                        <a href="index.php" class="<?php echo basename($_SERVER['PHP_SELF']) === 'index.php' ? 'bg-primary-50 text-primary-700 border-primary-500' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50 border-transparent'; ?> inline-flex items-center px-4 py-2 border-b-2 text-sm font-medium transition-all duration-200 rounded-t-lg">
                            <i class="fas fa-tachometer-alt mr-2"></i>แดชบอร์ด
                        </a>
                        <a href="assets.php" class="<?php echo basename($_SERVER['PHP_SELF']) === 'assets.php' ? 'bg-primary-50 text-primary-700 border-primary-500' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50 border-transparent'; ?> inline-flex items-center px-4 py-2 border-b-2 text-sm font-medium transition-all duration-200 rounded-t-lg">
                            <i class="fas fa-desktop mr-2"></i>จัดการทรัพสิน
                        </a>
                        <a href="storage.php" class="<?php echo basename($_SERVER['PHP_SELF']) === 'storage.php' ? 'bg-primary-50 text-primary-700 border-primary-500' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50 border-transparent'; ?> inline-flex items-center px-4 py-2 border-b-2 text-sm font-medium transition-all duration-200 rounded-t-lg">
                            <i class="fas fa-archive mr-2"></i>ตู้จัดเก็บ
                        </a>
                        <a href="transactions.php" class="<?php echo basename($_SERVER['PHP_SELF']) === 'transactions.php' ? 'bg-primary-50 text-primary-700 border-primary-500' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50 border-transparent'; ?> inline-flex items-center px-4 py-2 border-b-2 text-sm font-medium transition-all duration-200 rounded-t-lg">
                            <i class="fas fa-exchange-alt mr-2"></i>เบิก-คืน
                        </a>
                        <a href="reports.php" class="<?php echo basename($_SERVER['PHP_SELF']) === 'reports.php' ? 'bg-primary-50 text-primary-700 border-primary-500' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50 border-transparent'; ?> inline-flex items-center px-4 py-2 border-b-2 text-sm font-medium transition-all duration-200 rounded-t-lg">
                            <i class="fas fa-chart-bar mr-2"></i>รายงาน
                        </a>
                    </div>
                </div>
                <div class="hidden sm:ml-6 sm:flex sm:items-center">
                    <div class="ml-3 relative">
                        <div class="flex items-center space-x-4">
                            <div class="flex items-center px-3 py-2 rounded-lg bg-gray-50">
                                <div class="w-8 h-8 bg-gradient-to-br from-primary-500 to-primary-700 rounded-full flex items-center justify-center mr-3">
                                    <i class="fas fa-user text-white text-sm"></i>
                                </div>
                                <span class="text-gray-700 text-sm font-medium">
                                    <?php echo $_SESSION['full_name']; ?>
                                </span>
                            </div>
                            <a href="logout.php" class="flex items-center px-3 py-2 text-sm font-medium text-gray-600 hover:text-red-600 hover:bg-red-50 rounded-lg transition-all duration-200">
                                <i class="fas fa-sign-out-alt mr-2"></i>ออกจากระบบ
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Mobile menu button -->
                <div class="sm:hidden flex items-center">
                    <button type="button" class="mobile-menu-button inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-indigo-500">
                        <span class="sr-only">Open main menu</span>
                        <i class="fas fa-bars"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Mobile menu -->
        <div class="mobile-menu hidden sm:hidden">
            <div class="pt-2 pb-3 space-y-1">
                <a href="index.php" class="<?php echo basename($_SERVER['PHP_SELF']) === 'index.php' ? 'bg-indigo-50 border-indigo-500 text-indigo-700' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:border-gray-300 hover:text-gray-800'; ?> block pl-3 pr-4 py-2 border-l-4 text-base font-medium">
                    <i class="fas fa-tachometer-alt mr-2"></i>แดชบอร์ด
                </a>
                <a href="assets.php" class="<?php echo basename($_SERVER['PHP_SELF']) === 'assets.php' ? 'bg-indigo-50 border-indigo-500 text-indigo-700' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:border-gray-300 hover:text-gray-800'; ?> block pl-3 pr-4 py-2 border-l-4 text-base font-medium">
                    <i class="fas fa-desktop mr-2"></i>จัดการทรัพสิน
                </a>
                <a href="storage.php" class="<?php echo basename($_SERVER['PHP_SELF']) === 'storage.php' ? 'bg-indigo-50 border-indigo-500 text-indigo-700' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:border-gray-300 hover:text-gray-800'; ?> block pl-3 pr-4 py-2 border-l-4 text-base font-medium">
                    <i class="fas fa-archive mr-2"></i>ตู้จัดเก็บ
                </a>
                <a href="transactions.php" class="<?php echo basename($_SERVER['PHP_SELF']) === 'transactions.php' ? 'bg-indigo-50 border-indigo-500 text-indigo-700' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:border-gray-300 hover:text-gray-800'; ?> block pl-3 pr-4 py-2 border-l-4 text-base font-medium">
                    <i class="fas fa-exchange-alt mr-2"></i>เบิก-คืน
                </a>
                <a href="reports.php" class="<?php echo basename($_SERVER['PHP_SELF']) === 'reports.php' ? 'bg-indigo-50 border-indigo-500 text-indigo-700' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:border-gray-300 hover:text-gray-800'; ?> block pl-3 pr-4 py-2 border-l-4 text-base font-medium">
                    <i class="fas fa-chart-bar mr-2"></i>รายงาน
                </a>
            </div>
            <div class="pt-4 pb-3 border-t border-gray-200">
                <div class="flex items-center px-4">
                    <div class="flex-shrink-0">
                        <i class="fas fa-user-circle text-gray-400 text-2xl"></i>
                    </div>
                    <div class="ml-3">
                        <div class="text-base font-medium text-gray-800"><?php echo $_SESSION['full_name']; ?></div>
                        <div class="text-sm font-medium text-gray-500"><?php echo $_SESSION['username']; ?></div>
                    </div>
                </div>
                <div class="mt-3 space-y-1">
                    <a href="logout.php" class="block px-4 py-2 text-base font-medium text-gray-500 hover:text-gray-800 hover:bg-gray-100">
                        <i class="fas fa-sign-out-alt mr-2"></i>ออกจากระบบ
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Page Content -->
    <main class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
        <div class="glass-effect rounded-2xl shadow-xl p-6 min-h-[calc(100vh-200px)]">
            <?php if (isset($page_content)) echo $page_content; ?>
        </div>
    </main>

    <!-- Footer -->
    <footer class="nav-glass mt-12">
        <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col md:flex-row justify-between items-center">
                <p class="text-sm text-gray-600 mb-4 md:mb-0">
                    © 2025 ระบบจัดการทรัพสินไอที
                </p>
                <div class="flex items-center space-x-4 text-sm text-gray-500">
                    <span class="flex items-center">
                        <i class="fas fa-code mr-1 text-primary-500"></i>
                        PHP + Tailwind CSS
                    </span>
                    <span class="flex items-center">
                        <i class="fas fa-database mr-1 text-primary-500"></i>
                        MySQL
                    </span>
                </div>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        // Mobile menu toggle
        document.querySelector('.mobile-menu-button').addEventListener('click', function() {
            document.querySelector('.mobile-menu').classList.toggle('hidden');
        });

        // Auto-hide alerts
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert-auto-hide');
            alerts.forEach(function(alert) {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(function() {
                    alert.remove();
                }, 500);
            });
        }, 5000);

        // Confirm delete actions
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('confirm-delete')) {
                if (!confirm('คุณแน่ใจหรือไม่ที่จะลบข้อมูลนี้?')) {
                    e.preventDefault();
                }
            }
        });
    </script>
</body>
</html>
