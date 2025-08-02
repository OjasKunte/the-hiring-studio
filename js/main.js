// The Hiring Studio - Main JavaScript

// Global variables
let currentUser = null;
let currentJobs = [];
let currentPage = 1;
let jobsPerPage = 6;

// Initialize application
document.addEventListener('DOMContentLoaded', function() {
    initializeApp();
    setupEventListeners();
    checkUserAuthentication();
});

// Initialize application
function initializeApp() {
    showSection('home');
    loadJobCategories();
    updateNavigationUI();
}

// Setup event listeners
function setupEventListeners() {
    // Navigation smooth scrolling
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            const targetId = this.getAttribute('href').substring(1);
            showSection(targetId);
        });
    });

    // Authentication forms
    setupAuthenticationForms();
    
    // Job search
    setupJobSearch();
    
    // User type change in registration
    const userTypeSelect = document.getElementById('userType');
    if (userTypeSelect) {
        userTypeSelect.addEventListener('change', function() {
            const companyField = document.getElementById('companyNameField');
            if (this.value === 'company') {
                companyField.style.display = 'block';
                document.getElementById('companyName').required = true;
            } else {
                companyField.style.display = 'none';
                document.getElementById('companyName').required = false;
            }
        });
    }
}

// Check user authentication status
async function checkUserAuthentication() {
    try {
        const response = await fetch('php/auth.php?action=current_user');
        const data = await response.json();
        
        if (data.user) {
            currentUser = data.user;
            updateNavigationUI();
            setupDashboard();
        }
    } catch (error) {
        console.error('Error checking authentication:', error);
    }
}

// Update navigation UI based on user status
function updateNavigationUI() {
    const authNav = document.getElementById('auth-nav');
    
    if (currentUser) {
        authNav.innerHTML = `
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                    <i class="fas fa-user me-1"></i>${currentUser.first_name || currentUser.email}
                </a>
                <ul class="dropdown-menu">
                    <li><a class="dropdown-item" href="#" onclick="showSection('dashboard')">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                    </a></li>
                    <li><a class="dropdown-item" href="#" onclick="logout()">
                        <i class="fas fa-sign-out-alt me-2"></i>Logout
                    </a></li>
                </ul>
            </li>
        `;
    } else {
        authNav.innerHTML = `
            <li class="nav-item">
                <button class="btn btn-outline-light me-2" onclick="showAuthModal('login')">Login</button>
            </li>
            <li class="nav-item">
                <button class="btn btn-warning" onclick="showAuthModal('register')">Register</button>
            </li>
        `;
    }
}

// Show specific section
function showSection(sectionId) {
    // Hide all sections
    const sections = ['home', 'jobs', 'about', 'dashboard'];
    sections.forEach(id => {
        const element = document.getElementById(id);
        if (element) {
            element.style.display = 'none';
        }
    });
    
    // Show target section
    const targetSection = document.getElementById(sectionId);
    if (targetSection) {
        targetSection.style.display = 'block';
        targetSection.classList.add('fade-in');
        
        // Load section-specific content
        if (sectionId === 'jobs') {
            loadJobs();
        } else if (sectionId === 'dashboard' && currentUser) {
            setupDashboard();
        } else if (sectionId === 'dashboard' && !currentUser) {
            showAuthModal('login');
            return;
        }
    }
    
    // Update active nav link
    document.querySelectorAll('.nav-link').forEach(link => {
        link.classList.remove('active');
    });
    
    const activeLink = document.querySelector(`a[href="#${sectionId}"]`);
    if (activeLink) {
        activeLink.classList.add('active');
    }
}

// Setup authentication forms
function setupAuthenticationForms() {
    const loginForm = document.getElementById('loginForm');
    const registerForm = document.getElementById('registerForm');
    
    if (loginForm) {
        loginForm.addEventListener('submit', handleLogin);
    }
    
    if (registerForm) {
        registerForm.addEventListener('submit', handleRegistration);
    }
}

// Handle login form submission
async function handleLogin(e) {
    e.preventDefault();
    
    const formData = new FormData();
    formData.append('action', 'login');
    formData.append('email', document.getElementById('loginEmail').value);
    formData.append('password', document.getElementById('loginPassword').value);
    
    try {
        showLoading('loginForm');
        const response = await fetch('php/auth.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            currentUser = data.user;
            updateNavigationUI();
            closeAuthModal();
            showNotification('Login successful!', 'success');
            showSection('dashboard');
        } else {
            showNotification(data.message, 'error');
        }
    } catch (error) {
        console.error('Login error:', error);
        showNotification('An error occurred during login.', 'error');
    } finally {
        hideLoading('loginForm');
    }
}

// Handle registration form submission
async function handleRegistration(e) {
    e.preventDefault();
    
    const password = document.getElementById('registerPassword').value;
    const confirmPassword = document.getElementById('confirmPassword').value;
    
    if (password !== confirmPassword) {
        showNotification('Passwords do not match.', 'error');
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'register');
    formData.append('email', document.getElementById('registerEmail').value);
    formData.append('password', password);
    formData.append('user_type', document.getElementById('userType').value);
    formData.append('first_name', document.getElementById('firstName').value);
    formData.append('last_name', document.getElementById('lastName').value);
    formData.append('phone', document.getElementById('phone').value);
    
    if (document.getElementById('userType').value === 'company') {
        formData.append('company_name', document.getElementById('companyName').value);
    }
    
    try {
        showLoading('registerForm');
        const response = await fetch('php/auth.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            showNotification('Registration successful! Please login.', 'success');
            toggleAuthForm();
            document.getElementById('registerForm').reset();
        } else {
            showNotification(data.message, 'error');
        }
    } catch (error) {
        console.error('Registration error:', error);
        showNotification('An error occurred during registration.', 'error');
    } finally {
        hideLoading('registerForm');
    }
}

// Logout user
async function logout() {
    try {
        const formData = new FormData();
        formData.append('action', 'logout');
        
        const response = await fetch('php/auth.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            currentUser = null;
            updateNavigationUI();
            showSection('home');
            showNotification('Logged out successfully.', 'success');
        }
    } catch (error) {
        console.error('Logout error:', error);
        showNotification('An error occurred during logout.', 'error');
    }
}

// Show authentication modal
function showAuthModal(type) {
    const modal = new bootstrap.Modal(document.getElementById('authModal'));
    const title = document.getElementById('authModalTitle');
    const loginForm = document.getElementById('loginForm');
    const registerForm = document.getElementById('registerForm');
    const toggleText = document.getElementById('authToggleText');
    const toggleLink = document.getElementById('authToggleLink');
    
    if (type === 'login') {
        title.textContent = 'Login';
        loginForm.style.display = 'block';
        registerForm.style.display = 'none';
        toggleText.textContent = "Don't have an account?";
        toggleLink.textContent = 'Sign up here';
    } else {
        title.textContent = 'Register';
        loginForm.style.display = 'none';
        registerForm.style.display = 'block';
        toggleText.textContent = 'Already have an account?';
        toggleLink.textContent = 'Login here';
    }
    
    modal.show();
}

// Toggle between login and register forms
function toggleAuthForm() {
    const title = document.getElementById('authModalTitle');
    const loginForm = document.getElementById('loginForm');
    const registerForm = document.getElementById('registerForm');
    const toggleText = document.getElementById('authToggleText');
    const toggleLink = document.getElementById('authToggleLink');
    
    if (loginForm.style.display === 'none') {
        // Switch to login
        title.textContent = 'Login';
        loginForm.style.display = 'block';
        registerForm.style.display = 'none';
        toggleText.textContent = "Don't have an account?";
        toggleLink.textContent = 'Sign up here';
    } else {
        // Switch to register
        title.textContent = 'Register';
        loginForm.style.display = 'none';
        registerForm.style.display = 'block';
        toggleText.textContent = 'Already have an account?';
        toggleLink.textContent = 'Login here';
    }
}

// Close authentication modal
function closeAuthModal() {
    const modal = bootstrap.Modal.getInstance(document.getElementById('authModal'));
    if (modal) {
        modal.hide();
    }
}

// Setup job search functionality
function setupJobSearch() {
    const searchInput = document.getElementById('searchInput');
    const jobTypeFilter = document.getElementById('jobTypeFilter');
    const experienceFilter = document.getElementById('experienceFilter');
    
    if (searchInput) {
        searchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                searchJobs();
            }
        });
    }
    
    if (jobTypeFilter) {
        jobTypeFilter.addEventListener('change', searchJobs);
    }
    
    if (experienceFilter) {
        experienceFilter.addEventListener('change', searchJobs);
    }
}

// Load and display jobs
async function loadJobs(page = 1) {
    try {
        showJobsLoading();
        
        const searchParams = new URLSearchParams({
            action: 'get_jobs',
            page: page,
            limit: jobsPerPage,
            search: document.getElementById('searchInput')?.value || '',
            job_type: document.getElementById('jobTypeFilter')?.value || '',
            experience: document.getElementById('experienceFilter')?.value || ''
        });
        
        const response = await fetch(`php/jobs.php?${searchParams}`);
        const data = await response.json();
        
        if (data.success) {
            currentJobs = data.jobs;
            displayJobs(data.jobs);
            displayPagination(data.pagination);
        } else {
            showNotification(data.message, 'error');
        }
    } catch (error) {
        console.error('Error loading jobs:', error);
        showNotification('Error loading jobs.', 'error');
    }
}

// Display jobs in the UI
function displayJobs(jobs) {
    const jobListings = document.getElementById('jobListings');
    if (!jobListings) return;
    
    if (jobs.length === 0) {
        jobListings.innerHTML = `
            <div class="col-12 text-center py-5">
                <i class="fas fa-search fa-3x text-muted mb-3"></i>
                <h4>No jobs found</h4>
                <p class="text-muted">Try adjusting your search criteria.</p>
            </div>
        `;
        return;
    }
    
    jobListings.innerHTML = jobs.map(job => `
        <div class="col-md-6 col-lg-4 mb-4">
            <div class="job-card" onclick="showJobDetails(${job.id})">
                <h5>${job.title}</h5>
                <p class="company-name">${job.company_name}</p>
                <p class="text-muted mb-2">${job.location || 'Location not specified'}</p>
                <div class="mb-3">
                    <span class="job-badge ${job.job_type}">${formatJobType(job.job_type)}</span>
                    <span class="job-badge ${job.experience_level}">${formatExperienceLevel(job.experience_level)}</span>
                </div>
                <p class="job-description">${truncateText(job.description, 100)}</p>
                <div class="d-flex justify-content-between align-items-center mt-3">
                    <small class="text-muted">${formatDate(job.created_at)}</small>
                    ${job.salary_min ? `<span class="fw-bold text-success">${job.salary_min}${job.salary_max ? ' - 
     + job.salary_max : '+'}</span>` : ''}
                </div>
            </div>
        </div>
    `).join('');
}

// Search jobs
function searchJobs() {
    currentPage = 1;
    loadJobs(currentPage);
}

// Show job loading state
function showJobsLoading() {
    const jobListings = document.getElementById('jobListings');
    if (jobListings) {
        jobListings.innerHTML = `
            <div class="col-12">
                <div class="spinner-container">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            </div>
        `;
    }
}

// Display pagination
function displayPagination(pagination) {
    const paginationElement = document.getElementById('jobPagination');
    if (!paginationElement) return;
    
    const { current_page, total_pages, has_prev, has_next } = pagination;
    
    if (total_pages <= 1) {
        paginationElement.innerHTML = '';
        return;
    }
    
    let paginationHTML = '';
    
    // Previous button
    if (has_prev) {
        paginationHTML += `
            <li class="page-item">
                <a class="page-link" href="#" onclick="loadJobs(${current_page - 1})">Previous</a>
            </li>
        `;
    }
    
    // Page numbers
    for (let i = Math.max(1, current_page - 2); i <= Math.min(total_pages, current_page + 2); i++) {
        paginationHTML += `
            <li class="page-item ${i === current_page ? 'active' : ''}">
                <a class="page-link" href="#" onclick="loadJobs(${i})">${i}</a>
            </li>
        `;
    }
    
    // Next button
    if (has_next) {
        paginationHTML += `
            <li class="page-item">
                <a class="page-link" href="#" onclick="loadJobs(${current_page + 1})">Next</a>
            </li>
        `;
    }
    
    paginationElement.innerHTML = paginationHTML;
}

// Show job details modal
async function showJobDetails(jobId) {
    try {
        const response = await fetch(`php/jobs.php?action=get_job&id=${jobId}`);
        const data = await response.json();
        
        if (data.success) {
            displayJobDetailsModal(data.job);
        } else {
            showNotification(data.message, 'error');
        }
    } catch (error) {
        console.error('Error loading job details:', error);
        showNotification('Error loading job details.', 'error');
    }
}

// Display job details in modal
function displayJobDetailsModal(job) {
    const modal = new bootstrap.Modal(document.getElementById('jobDetailsModal'));
    const title = document.getElementById('jobDetailsTitle');
    const content = document.getElementById('jobDetailsContent');
    const footer = document.getElementById('jobDetailsFooter');
    
    title.textContent = job.title;
    
    content.innerHTML = `
        <div class="row">
            <div class="col-md-8">
                <h6 class="text-primary mb-3">${job.company_name}</h6>
                <div class="mb-3">
                    <span class="job-badge ${job.job_type}">${formatJobType(job.job_type)}</span>
                    <span class="job-badge ${job.experience_level}">${formatExperienceLevel(job.experience_level)}</span>
                </div>
                <p><strong>Location:</strong> ${job.location || 'Not specified'}</p>
                ${job.salary_min ? `<p><strong>Salary:</strong> ${job.salary_min}${job.salary_max ? ' - 
     + job.salary_max : '+'}</p>` : ''}
                <p><strong>Posted:</strong> ${formatDate(job.created_at)}</p>
                ${job.application_deadline ? `<p><strong>Deadline:</strong> ${formatDate(job.application_deadline)}</p>` : ''}
                
                <h6 class="mt-4 mb-3">Job Description</h6>
                <div class="job-description-full">${job.description}</div>
                
                ${job.requirements ? `
                    <h6 class="mt-4 mb-3">Requirements</h6>
                    <div class="job-requirements">${job.requirements}</div>
                ` : ''}
                
                ${job.skills_required ? `
                    <h6 class="mt-4 mb-3">Required Skills</h6>
                    <div class="skills-container">
                        ${job.skills_required.split(',').map(skill => 
                            `<span class="skill-tag">${skill.trim()}</span>`
                        ).join('')}
                    </div>
                ` : ''}
            </div>
        </div>
    `;
    
    // Footer with action buttons
    let footerHTML = '';
    if (currentUser && currentUser.user_type === 'student') {
        footerHTML = `
            <button type="button" class="btn btn-success" onclick="applyToJob(${job.id})">
                <i class="fas fa-paper-plane me-2"></i>Apply Now
            </button>
            <button type="button" class="btn btn-outline-primary" onclick="saveJob(${job.id})">
                <i class="fas fa-bookmark me-2"></i>Save Job
            </button>
        `;
    } else if (!currentUser) {
        footerHTML = `
            <p class="text-muted mb-0 me-3">Please login to apply for this job</p>
            <button type="button" class="btn btn-primary" onclick="showAuthModal('login')">Login</button>
        `;
    }
    
    footer.innerHTML = footerHTML;
    modal.show();
}

// Load job categories
async function loadJobCategories() {
    try {
        const response = await fetch('php/jobs.php?action=get_categories');
        const data = await response.json();
        
        if (data.success) {
            // Store categories for later use
            window.jobCategories = data.categories;
        }
    } catch (error) {
        console.error('Error loading job categories:', error);
    }
}

// Setup dashboard
function setupDashboard() {
    if (!currentUser) return;
    
    // Show/hide tabs based on user type
    const studentTabs = document.querySelectorAll('[id^="student-tabs"]');
    const companyTabs = document.querySelectorAll('[id^="company-tabs"]');
    
    if (currentUser.user_type === 'student') {
        studentTabs.forEach(tab => tab.style.display = 'block');
        companyTabs.forEach(tab => tab.style.display = 'none');
    } else {
        studentTabs.forEach(tab => tab.style.display = 'none');
        companyTabs.forEach(tab => tab.style.display = 'block');
    }
    
    // Load default dashboard content
    showDashboardTab('overview');
}

// Show dashboard tab content
function showDashboardTab(tabName) {
    // Update active tab
    document.querySelectorAll('.dashboard-sidebar .nav-link').forEach(link => {
        link.classList.remove('active');
    });
    
    event?.target?.classList.add('active');
    
    // Load tab content
    const content = document.getElementById('dashboard-content');
    if (!content) return;
    
    switch (tabName) {
        case 'overview':
            loadDashboardOverview();
            break;
        case 'applications':
            loadStudentApplications();
            break;
        case 'saved-jobs':
            loadSavedJobs();
            break;
        case 'post-job':
            loadJobPostForm();
            break;
        case 'my-jobs':
            loadCompanyJobs();
            break;
        case 'profile':
            loadProfileForm();
            break;
        case 'settings':
            loadSettingsForm();
            break;
        default:
            content.innerHTML = '<p>Content not found.</p>';
    }
}

// Load dashboard overview
function loadDashboardOverview() {
    const content = document.getElementById('dashboard-content');
    content.innerHTML = `
        <div class="dashboard-content-box">
            <h4>Welcome back, ${currentUser.first_name || currentUser.email}!</h4>
            <p class="text-muted">Here's your activity overview.</p>
            
            <div class="row mt-4">
                <div class="col-md-4 mb-3">
                    <div class="stat-card">
                        <h3 id="totalApplications">-</h3>
                        <p>Total Applications</p>
                    </div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="stat-card" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
                        <h3 id="activeJobs">-</h3>
                        <p>${currentUser.user_type === 'student' ? 'Saved Jobs' : 'Active Jobs'}</p>
                    </div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="stat-card" style="background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);">
                        <h3 id="profileViews">-</h3>
                        <p>Profile Views</p>
                    </div>
                </div>
            </div>
            
            <div class="row mt-4">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h6 class="mb-0">Recent Activity</h6>
                        </div>
                        <div class="card-body" id="recentActivity">
                            <p class="text-muted">Loading...</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header">
                            <h6 class="mb-0">Quick Actions</h6>
                        </div>
                        <div class="card-body">
                            ${currentUser.user_type === 'student' ? `
                                <button class="btn btn-primary btn-sm me-2 mb-2" onclick="showSection('jobs')">
                                    <i class="fas fa-search me-1"></i>Browse Jobs
                                </button>
                                <button class="btn btn-outline-primary btn-sm mb-2" onclick="showDashboardTab('profile')">
                                    <i class="fas fa-user me-1"></i>Update Profile
                                </button>
                            ` : `
                                <button class="btn btn-primary btn-sm me-2 mb-2" onclick="showDashboardTab('post-job')">
                                    <i class="fas fa-plus me-1"></i>Post New Job
                                </button>
                                <button class="btn btn-outline-primary btn-sm mb-2" onclick="showDashboardTab('my-jobs')">
                                    <i class="fas fa-briefcase me-1"></i>Manage Jobs
                                </button>
                            `}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Load dashboard statistics
    loadDashboardStats();
}

// Utility functions
function formatJobType(type) {
    const types = {
        'full-time': 'Full Time',
        'part-time': 'Part Time',
        'internship': 'Internship',
        'contract': 'Contract',
        'remote': 'Remote'
    };
    return types[type] || type;
}

function formatExperienceLevel(level) {
    const levels = {
        'entry': 'Entry Level',
        'mid': 'Mid Level',
        'senior': 'Senior Level'
    };
    return levels[level] || level;
}

function truncateText(text, maxLength) {
    if (text.length <= maxLength) return text;
    return text.substring(0, maxLength) + '...';
}

function formatDate(dateString) {
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    });
}

// Show notification toast
function showNotification(message, type = 'info') {
    const toast = document.getElementById('notificationToast');
    const toastMessage = document.getElementById('toastMessage');
    
    toastMessage.textContent = message;
    
    // Set toast style based on type
    toast.className = 'toast';
    if (type === 'success') {
        toast.classList.add('bg-success', 'text-white');
    } else if (type === 'error') {
        toast.classList.add('bg-danger', 'text-white');
    } else if (type === 'warning') {
        toast.classList.add('bg-warning', 'text-dark');
    } else {
        toast.classList.add('bg-info', 'text-white');
    }
    
    const bsToast = new bootstrap.Toast(toast);
    bsToast.show();
}

// Show loading state
function showLoading(elementId) {
    const element = document.getElementById(elementId);
    if (element) {
        element.classList.add('loading');
    }
}

// Hide loading state
function hideLoading(elementId) {
    const element = document.getElementById(elementId);
    if (element) {
        element.classList.remove('loading');
    }
}