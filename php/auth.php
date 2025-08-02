<?php
// php/auth.php - Authentication and user management

require_once 'config.php';

class AuthManager {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }
    
    // User registration
    public function register($userData) {
        try {
            // Validate input
            if (empty($userData['email']) || empty($userData['password']) || empty($userData['user_type'])) {
                throw new Exception('Email, password, and user type are required.');
            }
            
            if (!validateEmail($userData['email'])) {
                throw new Exception('Invalid email format.');
            }
            
            if (strlen($userData['password']) < 6) {
                throw new Exception('Password must be at least 6 characters long.');
            }
            
            if (!in_array($userData['user_type'], ['student', 'company'])) {
                throw new Exception('Invalid user type.');
            }
            
            // Check if email already exists
            $stmt = $this->db->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$userData['email']]);
            if ($stmt->fetch()) {
                throw new Exception('Email already registered.');
            }
            
            // Hash password
            $hashedPassword = hashPassword($userData['password']);
            
            // Insert user
            $stmt = $this->db->prepare("
                INSERT INTO users (email, password, user_type, first_name, last_name, phone) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $userData['email'],
                $hashedPassword,
                $userData['user_type'],
                $userData['first_name'] ?? '',
                $userData['last_name'] ?? '',
                $userData['phone'] ?? ''
            ]);
            
            $userId = $this->db->lastInsertId();
            
            // Create profile based on user type
            if ($userData['user_type'] === 'student') {
                $this->createStudentProfile($userId);
            } else {
                $this->createCompanyProfile($userId, $userData);
            }
            
            return [
                'success' => true,
                'message' => 'Registration successful.',
                'user_id' => $userId
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // User login
    public function login($email, $password) {
        try {
            if (empty($email) || empty($password)) {
                throw new Exception('Email and password are required.');
            }
            
            $stmt = $this->db->prepare("
                SELECT id, email, password, user_type, first_name, last_name, is_active 
                FROM users WHERE email = ?
            ");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if (!$user || !$user['is_active']) {
                throw new Exception('Invalid credentials or inactive account.');
            }
            
            if (!verifyPassword($password, $user['password'])) {
                throw new Exception('Invalid credentials.');
            }
            
            // Start session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_type'] = $user['user_type'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
            
            return [
                'success' => true,
                'message' => 'Login successful.',
                'user' => [
                    'id' => $user['id'],
                    'email' => $user['email'],
                    'user_type' => $user['user_type'],
                    'name' => $user['first_name'] . ' ' . $user['last_name']
                ]
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // User logout
    public function logout() {
        session_destroy();
        return [
            'success' => true,
            'message' => 'Logout successful.'
        ];
    }
    
    // Get current user info
    public function getCurrentUser() {
        if (!isset($_SESSION['user_id'])) {
            return null;
        }
        
        $stmt = $this->db->prepare("
            SELECT u.*, 
                   sp.college_name, sp.degree, sp.graduation_year, sp.skills as student_skills,
                   cp.company_name, cp.industry, cp.website
            FROM users u
            LEFT JOIN student_profiles sp ON u.id = sp.user_id
            LEFT JOIN company_profiles cp ON u.id = cp.user_id
            WHERE u.id = ? AND u.is_active = 1
        ");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch();
    }
    
    // Update user profile
    public function updateProfile($userId, $profileData) {
        try {
            $user = getUserById($userId);
            if (!$user) {
                throw new Exception('User not found.');
            }
            
            // Update basic user info
            if (isset($profileData['first_name']) || isset($profileData['last_name']) || isset($profileData['phone'])) {
                $stmt = $this->db->prepare("
                    UPDATE users 
                    SET first_name = ?, last_name = ?, phone = ?, updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ");
                $stmt->execute([
                    $profileData['first_name'] ?? $user['first_name'],
                    $profileData['last_name'] ?? $user['last_name'],
                    $profileData['phone'] ?? $user['phone'],
                    $userId
                ]);
            }
            
            // Update specific profile based on user type
            if ($user['user_type'] === 'student') {
                $this->updateStudentProfile($userId, $profileData);
            } else {
                $this->updateCompanyProfile($userId, $profileData);
            }
            
            return [
                'success' => true,
                'message' => 'Profile updated successfully.'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // Create student profile
    private function createStudentProfile($userId) {
        $stmt = $this->db->prepare("
            INSERT INTO student_profiles (user_id) VALUES (?)
        ");
        $stmt->execute([$userId]);
    }
    
    // Create company profile
    private function createCompanyProfile($userId, $userData) {
        $stmt = $this->db->prepare("
            INSERT INTO company_profiles (user_id, company_name) VALUES (?, ?)
        ");
        $stmt->execute([$userId, $userData['company_name'] ?? '']);
    }
    
    // Update student profile
    private function updateStudentProfile($userId, $profileData) {
        $fields = [];
        $values = [];
        
        $allowedFields = ['college_name', 'degree', 'graduation_year', 'cgpa', 'skills', 'bio', 'portfolio_url', 'linkedin_url', 'github_url'];
        
        foreach ($allowedFields as $field) {
            if (isset($profileData[$field])) {
                $fields[] = "$field = ?";
                $values[] = $profileData[$field];
            }
        }
        
        if (!empty($fields)) {
            $values[] = $userId;
            $stmt = $this->db->prepare("
                UPDATE student_profiles 
                SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP
                WHERE user_id = ?
            ");
            $stmt->execute($values);
        }
    }
    
    // Update company profile
    private function updateCompanyProfile($userId, $profileData) {
        $fields = [];
        $values = [];
        
        $allowedFields = ['company_name', 'industry', 'company_size', 'website', 'description', 'address', 'city', 'state', 'country'];
        
        foreach ($allowedFields as $field) {
            if (isset($profileData[$field])) {
                $fields[] = "$field = ?";
                $values[] = $profileData[$field];
            }
        }
        
        if (!empty($fields)) {
            $values[] = $userId;
            $stmt = $this->db->prepare("
                UPDATE company_profiles 
                SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP
                WHERE user_id = ?
            ");
            $stmt->execute($values);
        }
    }
    
    // Change password
    public function changePassword($userId, $currentPassword, $newPassword) {
        try {
            $user = getUserById($userId);
            if (!$user) {
                throw new Exception('User not found.');
            }
            
            if (!verifyPassword($currentPassword, $user['password'])) {
                throw new Exception('Current password is incorrect.');
            }
            
            if (strlen($newPassword) < 6) {
                throw new Exception('New password must be at least 6 characters long.');
            }
            
            $hashedPassword = hashPassword($newPassword);
            
            $stmt = $this->db->prepare("
                UPDATE users SET password = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?
            ");
            $stmt->execute([$hashedPassword, $userId]);
            
            return [
                'success' => true,
                'message' => 'Password changed successfully.'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $auth = new AuthManager();
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'register':
            $result = $auth->register($_POST);
            sendJsonResponse($result);
            break;
            
        case 'login':
            $result = $auth->login($_POST['email'] ?? '', $_POST['password'] ?? '');
            sendJsonResponse($result);
            break;
            
        case 'logout':
            $result = $auth->logout();
            sendJsonResponse($result);
            break;
            
        case 'update_profile':
            checkAuthentication();
            $result = $auth->updateProfile($_SESSION['user_id'], $_POST);
            sendJsonResponse($result);
            break;
            
        case 'change_password':
            checkAuthentication();
            $result = $auth->changePassword(
                $_SESSION['user_id'],
                $_POST['current_password'] ?? '',
                $_POST['new_password'] ?? ''
            );
            sendJsonResponse($result);
            break;
            
        default:
            sendJsonResponse(['error' => 'Invalid action'], 400);
    }
}

// Handle GET requests
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
    $auth = new AuthManager();
    
    switch ($_GET['action']) {
        case 'current_user':
            $user = $auth->getCurrentUser();
            sendJsonResponse(['user' => $user]);
            break;
            
        default:
            sendJsonResponse(['error' => 'Invalid action'], 400);
    }
}
?>