import axios from 'axios';

const api = axios.create({
    baseURL: '/api',
    withCredentials: true,
    headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
    },
});

// Response interceptor for error handling
api.interceptors.response.use(
    (response) => response,
    (error) => {
        if (error.response?.status === 401) {
            
            // Only redirect to login if we're not on a public route
            // Check if current path is a protected route (starts with /dashboard)
            const currentPath = window.location.pathname;
            const isProtectedRoute = currentPath.startsWith('/dashboard');
            
            if (isProtectedRoute) {
                window.location.href = '/login';
            }
        }
        return Promise.reject(error);
    }
);

export default api;
