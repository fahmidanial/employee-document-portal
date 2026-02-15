import { useEffect, useState } from 'react';
import Layout from '../../components/Layout';
import api from '../../services/api';

const INITIAL_FORM = {
    title: '',
    description: '',
};

const CategoryManagement = () => {
    const [categories, setCategories] = useState([]);
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);
    const [deletingId, setDeletingId] = useState(null);
    const [editingCategoryId, setEditingCategoryId] = useState(null);

    const [formData, setFormData] = useState(INITIAL_FORM);
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [fieldErrors, setFieldErrors] = useState({});

    const isEditMode = Boolean(editingCategoryId);

    const clearFeedback = () => {
        setMessage('');
        setError('');
        setFieldErrors({});
    };

    const resetForm = () => {
        setFormData(INITIAL_FORM);
        setEditingCategoryId(null);
    };

    const fetchCategories = async () => {
        setLoading(true);

        try {
            const response = await api.get('/categories');
            setCategories(Array.isArray(response.data) ? response.data : []);
        } catch (fetchError) {
            setError(fetchError.response?.data?.message || 'Failed to load categories.');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        fetchCategories();
    }, []);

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

    const startEdit = (category) => {
        clearFeedback();
        setEditingCategoryId(category.id);
        setFormData({
            title: category.title || '',
            description: category.description || '',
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

        const payload = {
            title: formData.title.trim(),
            description: formData.description.trim(),
        };

        try {
            if (isEditMode) {
                await api.patch(`/categories/${editingCategoryId}`, payload);
                setMessage('Category updated successfully.');
            } else {
                await api.post('/categories', payload);
                setMessage('Category created successfully.');
            }

            resetForm();
            await fetchCategories();
        } catch (submitError) {
            if (submitError.response?.status === 422) {
                setFieldErrors(submitError.response?.data?.errors || {});
                setError('Please fix the validation errors below.');
            } else {
                setError(submitError.response?.data?.message || 'Failed to save category.');
            }
        } finally {
            setSubmitting(false);
        }
    };

    const handleDelete = async (category) => {
        clearFeedback();

        const confirmed = window.confirm(
            `Delete category "${category.title}"? This action cannot be undone.`
        );

        if (!confirmed) {
            return;
        }

        setDeletingId(category.id);

        try {
            await api.delete(`/categories/${category.id}`);
            setMessage('Category deleted successfully.');

            if (editingCategoryId === category.id) {
                resetForm();
            }

            await fetchCategories();
        } catch (deleteError) {
            if (deleteError.response?.status === 409 || deleteError.response?.status === 422) {
                setError(deleteError.response?.data?.message || 'Unable to delete this category.');
            } else {
                setError(deleteError.response?.data?.message || 'Failed to delete category.');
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
                    <h1 className="text-2xl font-bold text-gray-900">Category Management</h1>
                    <p className="text-gray-500">Create, update, and organize document categories.</p>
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
                        {isEditMode ? 'Edit Category' : 'Create Category'}
                    </h2>

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div>
                            <label htmlFor="title" className="block text-sm font-medium text-gray-700 mb-1">
                                Category Title *
                            </label>
                            <input
                                id="title"
                                name="title"
                                type="text"
                                value={formData.title}
                                onChange={handleChange}
                                required
                                className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                            />
                            {fieldErrors.title && (
                                <p className="mt-1 text-sm text-red-600">{fieldErrors.title[0]}</p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="description" className="block text-sm font-medium text-gray-700 mb-1">
                                Description *
                            </label>
                            <textarea
                                id="description"
                                name="description"
                                value={formData.description}
                                onChange={handleChange}
                                rows={3}
                                required
                                className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                            />
                            {fieldErrors.description && (
                                <p className="mt-1 text-sm text-red-600">{fieldErrors.description[0]}</p>
                            )}
                        </div>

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
                                        ? 'Update Category'
                                        : 'Create Category'}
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
                        <h2 className="text-lg font-semibold text-gray-900">Categories</h2>
                    </div>

                    {categories.length === 0 ? (
                        <div className="text-center py-12 text-gray-500">No categories found.</div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200">
                                <thead className="bg-gray-50">
                                    <tr>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Title</th>
                                        <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                                        <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="bg-white divide-y divide-gray-200">
                                    {categories.map((category) => (
                                        <tr key={category.id} className="hover:bg-gray-50">
                                            <td className="px-6 py-4 text-sm font-medium text-gray-900">{category.title}</td>
                                            <td className="px-6 py-4 text-sm text-gray-600">{category.description}</td>
                                            <td className="px-6 py-4 text-right">
                                                <div className="inline-flex items-center gap-2">
                                                    <button
                                                        type="button"
                                                        onClick={() => startEdit(category)}
                                                        className="px-3 py-1.5 text-sm bg-gray-100 text-gray-700 rounded hover:bg-gray-200"
                                                    >
                                                        Edit
                                                    </button>
                                                    <button
                                                        type="button"
                                                        disabled={deletingId === category.id}
                                                        onClick={() => handleDelete(category)}
                                                        className="px-3 py-1.5 text-sm bg-red-100 text-red-700 rounded hover:bg-red-200 disabled:opacity-50"
                                                    >
                                                        {deletingId === category.id ? 'Deleting...' : 'Delete'}
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            </div>
        </Layout>
    );
};

export default CategoryManagement;
