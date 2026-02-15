import { useCallback, useEffect, useMemo, useState } from 'react';
import Layout from '../../components/Layout';
import api from '../../services/api';

const PAGE_SIZE = 20;

const INITIAL_FORM = {
    name: '',
    email: '',
    role: 'employee',
    department_id: '',
    password: '',
    password_confirmation: '',
};

const UserManagement = () => {
    const [users, setUsers] = useState([]);
    const [departments, setDepartments] = useState([]);
    const [loading, setLoading] = useState(true);
    const [pagination, setPagination] = useState({
        current_page: 1,
        last_page: 1,
        total: 0,
    });
    const [submitting, setSubmitting] = useState(false);
    const [deletingId, setDeletingId] = useState(null);
    const [editingUserId, setEditingUserId] = useState(null);

    const [formData, setFormData] = useState(INITIAL_FORM);
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [fieldErrors, setFieldErrors] = useState({});

    const isEditMode = Boolean(editingUserId);

    const currentUserId = useMemo(() => {
        const rawUser = localStorage.getItem('user');

        if (!rawUser) {
            return null;
        }

        try {
            const parsed = JSON.parse(rawUser);
            return parsed?.id ?? null;
        } catch {
            return null;
        }
    }, []);

    const requiresDepartment = formData.role === 'manager' || formData.role === 'employee';
    const currentPage = pagination.current_page;
    const showingFrom = users.length === 0 ? 0 : ((currentPage - 1) * PAGE_SIZE) + 1;
    const showingTo = users.length === 0 ? 0 : showingFrom + users.length - 1;

    const clearFeedback = () => {
        setMessage('');
        setError('');
        setFieldErrors({});
    };

    const resetForm = () => {
        setFormData(INITIAL_FORM);
        setEditingUserId(null);
    };

    const normalizeUserPayload = (payload) => {
        const normalized = {
            name: payload.name?.trim(),
            email: payload.email?.trim(),
            role: payload.role,
        };

        if (requiresDepartment) {
            normalized.department_id = payload.department_id ? Number(payload.department_id) : null;
        } else {
            normalized.department_id = null;
        }

        if (payload.password) {
            normalized.password = payload.password;
            normalized.password_confirmation = payload.password_confirmation;
        }

        return normalized;
    };

    const fetchDepartments = useCallback(async () => {
        const departmentsResponse = await api.get('/departments');
        setDepartments(Array.isArray(departmentsResponse.data) ? departmentsResponse.data : []);
    }, []);

    const fetchUsers = useCallback(async (pageToLoad = 1) => {
        setLoading(true);

        try {
            const usersResponse = await api.get('/users', {
                params: {
                    page: pageToLoad,
                    per_page: PAGE_SIZE,
                },
            });

            const payload = usersResponse.data;

            if (Array.isArray(payload)) {
                setUsers(payload);
                setPagination({
                    current_page: 1,
                    last_page: 1,
                    total: payload.length,
                });
                return;
            }

            const rows = Array.isArray(payload?.data) ? payload.data : [];
            const serverCurrentPage = Number(payload?.current_page ?? pageToLoad);
            const serverLastPage = Number(payload?.last_page ?? 1);
            const serverTotal = Number(payload?.total ?? rows.length);

            if (serverLastPage > 0 && serverCurrentPage > serverLastPage) {
                await fetchUsers(serverLastPage);
                return;
            }

            setUsers(rows);
            setPagination({
                current_page: serverCurrentPage,
                last_page: serverLastPage,
                total: serverTotal,
            });
        } catch (fetchError) {
            setError(fetchError.response?.data?.message || 'Failed to load user management data.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        const initialize = async () => {
            setMessage('');
            setError('');
            setFieldErrors({});
            setLoading(true);

            try {
                await fetchDepartments();
                await fetchUsers(1);
            } catch {
                setError('Failed to load user management data.');
                setLoading(false);
            }
        };

        initialize();
    }, [fetchDepartments, fetchUsers]);

    useEffect(() => {
        if (!requiresDepartment && formData.department_id !== '') {
            setFormData((prev) => ({ ...prev, department_id: '' }));
        }
    }, [requiresDepartment, formData.department_id]);

    const handleChange = (event) => {
        const { name, value } = event.target;

        setFormData((prev) => ({
            ...prev,
            [name]: value,
        }));

        if (fieldErrors[name]) {
            setFieldErrors((prev) => {
                const next = { ...prev };
                delete next[name];
                return next;
            });
        }
    };

    const startEdit = (user) => {
        clearFeedback();
        setEditingUserId(user.id);
        setFormData({
            name: user.name || '',
            email: user.email || '',
            role: user.role || 'employee',
            department_id: user.department_id ? String(user.department_id) : '',
            password: '',
            password_confirmation: '',
        });
    };

    const cancelEdit = () => {
        clearFeedback();
        resetForm();
    };

    const handleSubmit = async (event) => {
        event.preventDefault();
        clearFeedback();
        setSubmitting(true);

        try {
            const payload = normalizeUserPayload(formData);

            if (isEditMode) {
                await api.patch(`/users/${editingUserId}`, payload);
                setMessage('User updated successfully.');
            } else {
                await api.post('/users', payload);
                setMessage('User created successfully.');
            }

            resetForm();
            await fetchUsers(currentPage);
        } catch (submitError) {
            if (submitError.response?.status === 422) {
                setFieldErrors(submitError.response?.data?.errors || {});
                setError('Please fix the validation errors below.');
            } else {
                setError(submitError.response?.data?.message || 'Failed to save user.');
            }
        } finally {
            setSubmitting(false);
        }
    };

    const handleDelete = async (user) => {
        clearFeedback();

        const confirmed = window.confirm(
            `Delete user "${user.name}" (${user.email})? This action cannot be undone.`
        );

        if (!confirmed) {
            return;
        }

        setDeletingId(user.id);

        try {
            await api.delete(`/users/${user.id}`);
            setMessage('User deleted successfully.');

            if (editingUserId === user.id) {
                resetForm();
            }

            const nextPage = users.length === 1 && currentPage > 1
                ? currentPage - 1
                : currentPage;

            await fetchUsers(nextPage);
        } catch (deleteError) {
            if (deleteError.response?.status === 422 || deleteError.response?.status === 409) {
                setError(deleteError.response?.data?.message || 'Unable to delete this user.');
            } else {
                setError(deleteError.response?.data?.message || 'Failed to delete user.');
            }
        } finally {
            setDeletingId(null);
        }
    };

    if (loading) {
        return (
            <Layout>
                <div className="flex items-center justify-center py-16">
                    <div className="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600"></div>
                </div>
            </Layout>
        );
    }

    return (
        <Layout>
            <div className="max-w-6xl mx-auto space-y-6">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">User Management</h1>
                    <p className="text-gray-500">
                        Create, update, and manage user accounts.
                        {' '}
                        Showing {showingFrom}-{showingTo} of {pagination.total} users.
                    </p>
                </div>

                {message && (
                    <div className="p-4 bg-green-50 border border-green-200 rounded-lg text-green-700">
                        {message}
                    </div>
                )}

                {error && (
                    <div className="p-4 bg-red-50 border border-red-200 rounded-lg text-red-700">
                        {error}
                    </div>
                )}

                <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                    <h2 className="text-lg font-semibold text-gray-900 mb-4">
                        {isEditMode ? 'Edit User' : 'Create User'}
                    </h2>

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label htmlFor="name" className="block text-sm font-medium text-gray-700 mb-1">
                                    Name *
                                </label>
                                <input
                                    id="name"
                                    name="name"
                                    type="text"
                                    value={formData.name}
                                    onChange={handleChange}
                                    required
                                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                                />
                                {fieldErrors.name && (
                                    <p className="mt-1 text-sm text-red-600">{fieldErrors.name[0]}</p>
                                )}
                            </div>

                            <div>
                                <label htmlFor="email" className="block text-sm font-medium text-gray-700 mb-1">
                                    Email *
                                </label>
                                <input
                                    id="email"
                                    name="email"
                                    type="email"
                                    value={formData.email}
                                    onChange={handleChange}
                                    required
                                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                                />
                                {fieldErrors.email && (
                                    <p className="mt-1 text-sm text-red-600">{fieldErrors.email[0]}</p>
                                )}
                            </div>

                            <div>
                                <label htmlFor="role" className="block text-sm font-medium text-gray-700 mb-1">
                                    Role *
                                </label>
                                <select
                                    id="role"
                                    name="role"
                                    value={formData.role}
                                    onChange={handleChange}
                                    required
                                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                                >
                                    <option value="admin">Admin</option>
                                    <option value="manager">Manager</option>
                                    <option value="employee">Employee</option>
                                </select>
                                {fieldErrors.role && (
                                    <p className="mt-1 text-sm text-red-600">{fieldErrors.role[0]}</p>
                                )}
                            </div>

                            <div>
                                <label htmlFor="department_id" className="block text-sm font-medium text-gray-700 mb-1">
                                    Department {requiresDepartment ? '*' : '(Optional for admin)'}
                                </label>
                                <select
                                    id="department_id"
                                    name="department_id"
                                    value={formData.department_id}
                                    onChange={handleChange}
                                    required={requiresDepartment}
                                    disabled={!requiresDepartment}
                                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none disabled:bg-gray-100"
                                >
                                    <option value="">Select Department</option>
                                    {departments.map((department) => (
                                        <option key={department.id} value={department.id}>
                                            {department.name}
                                        </option>
                                    ))}
                                </select>
                                {fieldErrors.department_id && (
                                    <p className="mt-1 text-sm text-red-600">{fieldErrors.department_id[0]}</p>
                                )}
                            </div>

                            <div>
                                <label htmlFor="password" className="block text-sm font-medium text-gray-700 mb-1">
                                    Password {isEditMode ? '(Leave blank to keep current password)' : '*'}
                                </label>
                                <input
                                    id="password"
                                    name="password"
                                    type="password"
                                    value={formData.password}
                                    onChange={handleChange}
                                    required={!isEditMode}
                                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                                />
                                {fieldErrors.password && (
                                    <p className="mt-1 text-sm text-red-600">{fieldErrors.password[0]}</p>
                                )}
                            </div>

                            <div>
                                <label htmlFor="password_confirmation" className="block text-sm font-medium text-gray-700 mb-1">
                                    Confirm Password {isEditMode ? '(Only if changing password)' : '*'}
                                </label>
                                <input
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    type="password"
                                    value={formData.password_confirmation}
                                    onChange={handleChange}
                                    required={!isEditMode || !!formData.password}
                                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                                />
                            </div>
                        </div>

                        {fieldErrors.request && (
                            <p className="text-sm text-red-600">{fieldErrors.request[0]}</p>
                        )}

                        <div className="flex items-center gap-3">
                            <button
                                type="submit"
                                disabled={submitting}
                                className="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition disabled:opacity-50"
                            >
                                {submitting
                                    ? isEditMode
                                        ? 'Updating...'
                                        : 'Creating...'
                                    : isEditMode
                                        ? 'Update User'
                                        : 'Create User'}
                            </button>

                            {isEditMode && (
                                <button
                                    type="button"
                                    onClick={cancelEdit}
                                    className="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition"
                                >
                                    Cancel Edit
                                </button>
                            )}
                        </div>
                    </form>
                </div>

                <div className="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                    <div className="px-6 py-4 border-b border-gray-100">
                        <h2 className="text-lg font-semibold text-gray-900">Users</h2>
                        <p className="text-sm text-gray-500 mt-1">Page size: {PAGE_SIZE} users</p>
                    </div>

                    {users.length === 0 ? (
                        <div className="text-center py-12 text-gray-500">No users found.</div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200">
                                <thead className="bg-gray-50">
                                    <tr>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Role</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                                        <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="bg-white divide-y divide-gray-200">
                                    {users.map((user) => {
                                        const isCurrentUser = currentUserId && user.id === currentUserId;

                                        return (
                                            <tr key={user.id} className="hover:bg-gray-50">
                                                <td className="px-6 py-4 text-sm font-medium text-gray-900">{user.name}</td>
                                                <td className="px-6 py-4 text-sm text-gray-600">{user.email}</td>
                                                <td className="px-6 py-4 text-sm text-gray-600 capitalize">{user.role}</td>
                                                <td className="px-6 py-4 text-sm text-gray-600">{user.department?.name || '-'}</td>
                                                <td className="px-6 py-4 text-right">
                                                    <div className="inline-flex items-center gap-2">
                                                        <button
                                                            type="button"
                                                            onClick={() => startEdit(user)}
                                                            className="px-3 py-1.5 text-sm bg-gray-100 text-gray-700 rounded hover:bg-gray-200"
                                                        >
                                                            Edit
                                                        </button>
                                                        <button
                                                            type="button"
                                                            disabled={isCurrentUser || deletingId === user.id}
                                                            onClick={() => handleDelete(user)}
                                                            className="px-3 py-1.5 text-sm bg-red-100 text-red-700 rounded hover:bg-red-200 disabled:opacity-50"
                                                            title={isCurrentUser ? 'You cannot delete your own account.' : 'Delete user'}
                                                        >
                                                            {deletingId === user.id ? 'Deleting...' : 'Delete'}
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {pagination.last_page > 1 && (
                        <div className="px-6 py-4 border-t border-gray-200 flex items-center justify-between">
                            <p className="text-sm text-gray-500">
                                Page {pagination.current_page} of {pagination.last_page}
                            </p>
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => fetchUsers(pagination.current_page - 1)}
                                    disabled={loading || pagination.current_page <= 1}
                                    className="px-3 py-1 text-sm border border-gray-300 rounded hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    Previous
                                </button>
                                <button
                                    type="button"
                                    onClick={() => fetchUsers(pagination.current_page + 1)}
                                    disabled={loading || pagination.current_page >= pagination.last_page}
                                    className="px-3 py-1 text-sm border border-gray-300 rounded hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    Next
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </Layout>
    );
};

export default UserManagement;
