<?php
// php/jobs.php - Job management and operations

require_once 'config.php';

class JobManager {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }
    
    // Get jobs with pagination and filters
    public function getJobs($page = 1, $limit = 6, $filters = []) {
        try {
            $offset = ($page - 1) * $limit;
            $whereConditions = ['j.is_active = 1'];
            $params = [];
            
            // Build WHERE conditions based on filters
            if (!empty($filters['search'])) {
                $whereConditions[] = "(j.title LIKE ? OR j.description LIKE ? OR cp.company_name LIKE ? OR j.skills_required LIKE ?)";
                $searchTerm = '%' . $filters['search'] . '%';
                $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
            }
            
            if (!empty($filters['job_type'])) {
                $whereConditions[] = "j.job_type = ?";
                $params[] = $filters['job_type'];
            }
            
            if (!empty($filters['experience'])) {
                $whereConditions[] = "j.experience_level = ?";
                $params[] = $filters['experience'];
            }
            
            if (!empty($filters['location'])) {
                $whereConditions[] = "j.location LIKE ?";
                $params[] = '%' . $filters['location'] . '%';
            }
            
            $whereClause = implode(' AND ', $whereConditions);
            
            // Get total count for pagination
            $countQuery = "
                SELECT COUNT(*) as total
                FROM jobs j
                JOIN company_profiles cp ON j.company_id = cp.user_id
                WHERE $whereClause
            ";
            
            $countStmt = $this->db->prepare($countQuery);
            $countStmt->execute($params);
            $totalJobs = $countStmt->fetch()['total'];
            
            // Get jobs
            $jobsQuery = "
                SELECT j.*, cp.company_name, cp.logo_path, cp.website
                FROM jobs j
                JOIN company_profiles cp ON j.company_id = cp.user_id
                WHERE $whereClause
                ORDER BY j.created_at DESC
                LIMIT ? OFFSET ?
            ";
            
            $params[] = $limit;
            $params[] = $offset;
            
            $stmt = $this->db->prepare($jobsQuery);
            $stmt->execute($params);
            $jobs = $stmt->fetchAll();
            
            // Calculate pagination info
            $totalPages = ceil($totalJobs / $limit);
            $pagination = [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_jobs' => $totalJobs,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages
            ];
            
            return [
                'success' => true,
                'jobs' => $jobs,
                'pagination' => $pagination
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error retrieving jobs: ' . $e->getMessage()
            ];
        }
    }
    
    // Get single job by ID
    public function getJobById($jobId) {
        try {
            $stmt = $this->db->prepare("
                SELECT j.*, cp.company_name, cp.logo_path, cp.website, cp.description as company_description,
                       u.email as company_email, u.phone as company_phone
                FROM jobs j
                JOIN company_profiles cp ON j.company_id = cp.user_id
                JOIN users u ON j.company_id = u.id
                WHERE j.id = ? AND j.is_active = 1
            ");
            
            $stmt->execute([$jobId]);
            $job = $stmt->fetch();
            
            if (!$job) {
                throw new Exception('Job not found or inactive.');
            }
            
            return [
                'success' => true,
                'job' => $job
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // Post a new job (company only)
    public function postJob($companyId, $jobData) {
        try {
            // Validate required fields
            $requiredFields = ['title', 'description', 'job_type'];
    // Post a new job (company only)
    public function postJob($companyId, $jobData) {
        try {
            // Validate required fields
            $requiredFields = ['title', 'description', 'job_type'];
            foreach ($requiredFields as $field) {
                if (empty($jobData[$field])) {
                    throw new Exception("$field is required.");
                }
            }
            
            // Validate job type
            $validJobTypes = ['full-time', 'part-time', 'internship', 'contract', 'remote'];
            if (!in_array($jobData['job_type'], $validJobTypes)) {
                throw new Exception('Invalid job type.');
            }
            
            // Validate experience level
            $validExperienceLevels = ['entry', 'mid', 'senior'];
            if (!empty($jobData['experience_level']) && !in_array($jobData['experience_level'], $validExperienceLevels)) {
                throw new Exception('Invalid experience level.');
            }
            
            // Insert job
            $stmt = $this->db->prepare("
                INSERT INTO jobs (
                    company_id, title, description, requirements, job_type, 
                    experience_level, salary_min, salary_max, location, 
                    skills_required, application_deadline
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $companyId,
                $jobData['title'],
                $jobData['description'],
                $jobData['requirements'] ?? '',
                $jobData['job_type'],
                $jobData['experience_level'] ?? 'entry',
                !empty($jobData['salary_min']) ? $jobData['salary_min'] : null,
                !empty($jobData['salary_max']) ? $jobData['salary_max'] : null,
                $jobData['location'] ?? '',
                $jobData['skills_required'] ?? '',
                !empty($jobData['application_deadline']) ? $jobData['application_deadline'] : null
            ]);
            
            $jobId = $this->db->lastInsertId();
            
            // Handle job categories if provided
            if (!empty($jobData['categories'])) {
                $this->assignJobCategories($jobId, $jobData['categories']);
            }
            
            return [
                'success' => true,
                'message' => 'Job posted successfully.',
                'job_id' => $jobId
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // Update job (company only)
    public function updateJob($jobId, $companyId, $jobData) {
        try {
            // Check if job belongs to company
            $stmt = $this->db->prepare("SELECT id FROM jobs WHERE id = ? AND company_id = ?");
            $stmt->execute([$jobId, $companyId]);
            if (!$stmt->fetch()) {
                throw new Exception('Job not found or access denied.');
            }
            
            // Build update query dynamically
            $updateFields = [];
            $params = [];
            
            $allowedFields = [
                'title', 'description', 'requirements', 'job_type', 
                'experience_level', 'salary_min', 'salary_max', 
                'location', 'skills_required', 'application_deadline', 'is_active'
            ];
            
            foreach ($allowedFields as $field) {
                if (isset($jobData[$field])) {
                    $updateFields[] = "$field = ?";
                    $params[] = $jobData[$field];
                }
            }
            
            if (empty($updateFields)) {
                throw new Exception('No fields to update.');
            }
            
            $params[] = $jobId;
            
            $stmt = $this->db->prepare("
                UPDATE jobs 
                SET " . implode(', ', $updateFields) . ", updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            
            $stmt->execute($params);
            
            return [
                'success' => true,
                'message' => 'Job updated successfully.'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // Get company's jobs
    public function getCompanyJobs($companyId, $page = 1, $limit = 10) {
        try {
            $offset = ($page - 1) * $limit;
            
            // Get total count
            $countStmt = $this->db->prepare("SELECT COUNT(*) as total FROM jobs WHERE company_id = ?");
            $countStmt->execute([$companyId]);
            $totalJobs = $countStmt->fetch()['total'];
            
            // Get jobs
            $stmt = $this->db->prepare("
                SELECT j.*, 
                       COUNT(ja.id) as application_count
                FROM jobs j
                LEFT JOIN job_applications ja ON j.id = ja.job_id
                WHERE j.company_id = ?
                GROUP BY j.id
                ORDER BY j.created_at DESC
                LIMIT ? OFFSET ?
            ");
            
            $stmt->execute([$companyId, $limit, $offset]);
            $jobs = $stmt->fetchAll();
            
            $totalPages = ceil($totalJobs / $limit);
            $pagination = [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_jobs' => $totalJobs,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages
            ];
            
            return [
                'success' => true,
                'jobs' => $jobs,
                'pagination' => $pagination
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error retrieving company jobs: ' . $e->getMessage()
            ];
        }
    }
    
    // Apply to job (student only)
    public function applyToJob($jobId, $studentId, $coverLetter = '') {
        try {
            // Check if job exists and is active
            $stmt = $this->db->prepare("SELECT id FROM jobs WHERE id = ? AND is_active = 1");
            $stmt->execute([$jobId]);
            if (!$stmt->fetch()) {
                throw new Exception('Job not found or inactive.');
            }
            
            // Check if already applied
            $stmt = $this->db->prepare("SELECT id FROM job_applications WHERE job_id = ? AND student_id = ?");
            $stmt->execute([$jobId, $studentId]);
            if ($stmt->fetch()) {
                throw new Exception('You have already applied to this job.');
            }
            
            // Insert application
            $stmt = $this->db->prepare("
                INSERT INTO job_applications (job_id, student_id, cover_letter) 
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$jobId, $studentId, $coverLetter]);
            
            return [
                'success' => true,
                'message' => 'Application submitted successfully.'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // Save job for later (student only)
    public function saveJob($jobId, $studentId) {
        try {
            // Check if job exists
            $stmt = $this->db->prepare("SELECT id FROM jobs WHERE id = ? AND is_active = 1");
            $stmt->execute([$jobId]);
            if (!$stmt->fetch()) {
                throw new Exception('Job not found.');
            }
            
            // Check if already saved
            $stmt = $this->db->prepare("SELECT id FROM saved_jobs WHERE job_id = ? AND student_id = ?");
            $stmt->execute([$jobId, $studentId]);
            if ($stmt->fetch()) {
                throw new Exception('Job already saved.');
            }
            
            // Save job
            $stmt = $this->db->prepare("INSERT INTO saved_jobs (job_id, student_id) VALUES (?, ?)");
            $stmt->execute([$jobId, $studentId]);
            
            return [
                'success' => true,
                'message' => 'Job saved successfully.'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // Get student's applications
    public function getStudentApplications($studentId, $page = 1, $limit = 10) {
        try {
            $offset = ($page - 1) * $limit;
            
            $stmt = $this->db->prepare("
                SELECT ja.*, j.title, j.job_type, j.location, cp.company_name,
                       ja.application_status, ja.applied_at
                FROM job_applications ja
                JOIN jobs j ON ja.job_id = j.id
                JOIN company_profiles cp ON j.company_id = cp.user_id
                WHERE ja.student_id = ?
                ORDER BY ja.applied_at DESC
                LIMIT ? OFFSET ?
            ");
            
            $stmt->execute([$studentId, $limit, $offset]);
            $applications = $stmt->fetchAll();
            
            return [
                'success' => true,
                'applications' => $applications
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error retrieving applications: ' . $e->getMessage()
            ];
        }
    }
    
    // Get student's saved jobs
    public function getSavedJobs($studentId, $page = 1, $limit = 10) {
        try {
            $offset = ($page - 1) * $limit;
            
            $stmt = $this->db->prepare("
                SELECT sj.*, j.title, j.job_type, j.location, j.salary_min, j.salary_max,
                       cp.company_name, sj.saved_at
                FROM saved_jobs sj
                JOIN jobs j ON sj.job_id = j.id
                JOIN company_profiles cp ON j.company_id = cp.user_id
                WHERE sj.student_id = ? AND j.is_active = 1
                ORDER BY sj.saved_at DESC
                LIMIT ? OFFSET ?
            ");
            
            $stmt->execute([$studentId, $limit, $offset]);
            $savedJobs = $stmt->fetchAll();
            
            return [
                'success' => true,
                'saved_jobs' => $savedJobs
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error retrieving saved jobs: ' . $e->getMessage()
            ];
        }
    }
    
    // Get job categories
    public function getJobCategories() {
        try {
            $stmt = $this->db->prepare("SELECT * FROM job_categories ORDER BY name");
            $stmt->execute();
            $categories = $stmt->fetchAll();
            
            return [
                'success' => true,
                'categories' => $categories
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error retrieving categories: ' . $e->getMessage()
            ];
        }
    }
    
    // Update application status (company only)
    public function updateApplicationStatus($applicationId, $companyId, $status) {
        try {
            $validStatuses = ['pending', 'reviewed', 'shortlisted', 'rejected', 'hired'];
            if (!in_array($status, $validStatuses)) {
                throw new Exception('Invalid application status.');
            }
            
            // Check if application belongs to company's job
            $stmt = $this->db->prepare("
                SELECT ja.id 
                FROM job_applications ja
                JOIN jobs j ON ja.job_id = j.id
                WHERE ja.id = ? AND j.company_id = ?
            ");
            $stmt->execute([$applicationId, $companyId]);
            
            if (!$stmt->fetch()) {
                throw new Exception('Application not found or access denied.');
            }
            
            // Update status
            $stmt = $this->db->prepare("
                UPDATE job_applications 
                SET application_status = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $stmt->execute([$status, $applicationId]);
            
            return [
                'success' => true,
                'message' => 'Application status updated successfully.'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // Get job applications for a specific job (company only)
    public function getJobApplications($jobId, $companyId, $page = 1, $limit = 10) {
        try {
            // Verify job belongs to company
            $stmt = $this->db->prepare("SELECT id FROM jobs WHERE id = ? AND company_id = ?");
            $stmt->execute([$jobId, $companyId]);
            if (!$stmt->fetch()) {
                throw new Exception('Job not found or access denied.');
            }
            
            $offset = ($page - 1) * $limit;
            
            $stmt = $this->db->prepare("
                SELECT ja.*, u.first_name, u.last_name, u.email, u.phone,
                       sp.college_name, sp.degree, sp.graduation_year, sp.cgpa,
                       sp.skills, sp.resume_path, sp.linkedin_url
                FROM job_applications ja
                JOIN users u ON ja.student_id = u.id
                LEFT JOIN student_profiles sp ON ja.student_id = sp.user_id
                WHERE ja.job_id = ?
                ORDER BY ja.applied_at DESC
                LIMIT ? OFFSET ?
            ");
            
            $stmt->execute([$jobId, $limit, $offset]);
            $applications = $stmt->fetchAll();
            
            return [
                'success' => true,
                'applications' => $applications
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // Remove saved job
    public function removeSavedJob($jobId, $studentId) {
        try {
            $stmt = $this->db->prepare("DELETE FROM saved_jobs WHERE job_id = ? AND student_id = ?");
            $stmt->execute([$jobId, $studentId]);
            
            return [
                'success' => true,
                'message' => 'Job removed from saved list.'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    // Assign categories to job
    private function assignJobCategories($jobId, $categoryIds) {
        if (!is_array($categoryIds)) {
            $categoryIds = [$categoryIds];
        }
        
        foreach ($categoryIds as $categoryId) {
            $stmt = $this->db->prepare("
                INSERT IGNORE INTO job_category_mapping (job_id, category_id) 
                VALUES (?, ?)
            ");
            $stmt->execute([$jobId, $categoryId]);
        }
    }
    
    // Get dashboard statistics
    public function getDashboardStats($userId, $userType) {
        try {
            $stats = [];
            
            if ($userType === 'student') {
                // Student statistics
                $stmt = $this->db->prepare("SELECT COUNT(*) as total FROM job_applications WHERE student_id = ?");
                $stmt->execute([$userId]);
                $stats['total_applications'] = $stmt->fetch()['total'];
                
                $stmt = $this->db->prepare("SELECT COUNT(*) as total FROM saved_jobs WHERE student_id = ?");
                $stmt->execute([$userId]);
                $stats['saved_jobs'] = $stmt->fetch()['total'];
                
                $stmt = $this->db->prepare("
                    SELECT COUNT(*) as total 
                    FROM job_applications 
                    WHERE student_id = ? AND application_status = 'shortlisted'
                ");
                $stmt->execute([$userId]);
                $stats['shortlisted'] = $stmt->fetch()['total'];
                
            } else {
                // Company statistics
                $stmt = $this->db->prepare("SELECT COUNT(*) as total FROM jobs WHERE company_id = ?");
                $stmt->execute([$userId]);
                $stats['total_jobs'] = $stmt->fetch()['total'];
                
                $stmt = $this->db->prepare("SELECT COUNT(*) as total FROM jobs WHERE company_id = ? AND is_active = 1");
                $stmt->execute([$userId]);
                $stats['active_jobs'] = $stmt->fetch()['total'];
                
                $stmt = $this->db->prepare("
                    SELECT COUNT(*) as total 
                    FROM job_applications ja
                    JOIN jobs j ON ja.job_id = j.id
                    WHERE j.company_id = ?
                ");
                $stmt->execute([$userId]);
                $stats['total_applications'] = $stmt->fetch()['total'];
            }
            
            return [
                'success' => true,
                'stats' => $stats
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
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $jobManager = new JobManager();
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_jobs':
            $page = intval($_GET['page'] ?? 1);
            $limit = intval($_GET['limit'] ?? 6);
            $filters = [
                'search' => $_GET['search'] ?? '',
                'job_type' => $_GET['job_type'] ?? '',
                'experience' => $_GET['experience'] ?? '',
                'location' => $_GET['location'] ?? ''
            ];
            $result = $jobManager->getJobs($page, $limit, $filters);
            sendJsonResponse($result);
            break;
            
        case 'get_job':
            $jobId = intval($_GET['id'] ?? 0);
            if ($jobId <= 0) {
                sendJsonResponse(['error' => 'Invalid job ID'], 400);
            }
            $result = $jobManager->getJobById($jobId);
            sendJsonResponse($result);
            break;
            
        case 'get_categories':
            $result = $jobManager->getJobCategories();
            sendJsonResponse($result);
            break;
            
        case 'get_company_jobs':
            checkAuthentication();
            $page = intval($_GET['page'] ?? 1);
            $limit = intval($_GET['limit'] ?? 10);
            $result = $jobManager->getCompanyJobs($_SESSION['user_id'], $page, $limit);
            sendJsonResponse($result);
            break;
            
        case 'get_student_applications':
            checkAuthentication();
            $page = intval($_GET['page'] ?? 1);
            $limit = intval($_GET['limit'] ?? 10);
            $result = $jobManager->getStudentApplications($_SESSION['user_id'], $page, $limit);
            sendJsonResponse($result);
            break;
            
        case 'get_saved_jobs':
            checkAuthentication();
            $page = intval($_GET['page'] ?? 1);
            $limit = intval($_GET['limit'] ?? 10);
            $result = $jobManager->getSavedJobs($_SESSION['user_id'], $page, $limit);
            sendJsonResponse($result);
            break;
            
        case 'get_job_applications':
            checkAuthentication();
            $jobId = intval($_GET['job_id'] ?? 0);
            $page = intval($_GET['page'] ?? 1);
            $limit = intval($_GET['limit'] ?? 10);
            $result = $jobManager->getJobApplications($jobId, $_SESSION['user_id'], $page, $limit);
            sendJsonResponse($result);
            break;
            
        case 'get_dashboard_stats':
            checkAuthentication();
            $result = $jobManager->getDashboardStats($_SESSION['user_id'], $_SESSION['user_type']);
            sendJsonResponse($result);
            break;
            
        default:
            sendJsonResponse(['error' => 'Invalid action'], 400);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkAuthentication();
    $jobManager = new JobManager();
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'post_job':
            if ($_SESSION['user_type'] !== 'company') {
                sendJsonResponse(['error' => 'Access denied'], 403);
            }
            $result = $jobManager->postJob($_SESSION['user_id'], $_POST);
            sendJsonResponse($result);
            break;
            
        case 'update_job':
            if ($_SESSION['user_type'] !== 'company') {
                sendJsonResponse(['error' => 'Access denied'], 403);
            }
            $jobId = intval($_POST['job_id'] ?? 0);
            $result = $jobManager->updateJob($jobId, $_SESSION['user_id'], $_POST);
            sendJsonResponse($result);
            break;
            
        case 'apply_job':
            if ($_SESSION['user_type'] !== 'student') {
                sendJsonResponse(['error' => 'Access denied'], 403);
            }
            $jobId = intval($_POST['job_id'] ?? 0);
            $coverLetter = $_POST['cover_letter'] ?? '';
            $result = $jobManager->applyToJob($jobId, $_SESSION['user_id'], $coverLetter);
            sendJsonResponse($result);
            break;
            
        case 'save_job':
            if ($_SESSION['user_type'] !== 'student') {
                sendJsonResponse(['error' => 'Access denied'], 403);
            }
            $jobId = intval($_POST['job_id'] ?? 0);
            $result = $jobManager->saveJob($jobId, $_SESSION['user_id']);
            sendJsonResponse($result);
            break;
            
        case 'remove_saved_job':
            if ($_SESSION['user_type'] !== 'student') {
                sendJsonResponse(['error' => 'Access denied'], 403);
            }
            $jobId = intval($_POST['job_id'] ?? 0);
            $result = $jobManager->removeSavedJob($jobId, $_SESSION['user_id']);
            sendJsonResponse($result);
            break;
            
        case 'update_application_status':
            if ($_SESSION['user_type'] !== 'company') {
                sendJsonResponse(['error' => 'Access denied'], 403);
            }
            $applicationId = intval($_POST['application_id'] ?? 0);
            $status = $_POST['status'] ?? '';
            $result = $jobManager->updateApplicationStatus($applicationId, $_SESSION['user_id'], $status);
            sendJsonResponse($result);
            break;
            
        default:
            sendJsonResponse(['error' => 'Invalid action'], 400);
    }
}
?>