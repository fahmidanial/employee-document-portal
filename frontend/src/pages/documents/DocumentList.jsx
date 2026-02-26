import { useState, useEffect, useMemo } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useAuth } from '../../context/useAuth';
import Layout from '../../components/Layout';
import api from '../../services/api';

const DEFAULT_SORT_BY = 'date';
const DEFAULT_SORT_DIR = 'desc';
const PAGE_SIZE = 20;

const DocumentList = () => {
    const { isAdmin, isManager } = useAuth();
    const [searchParams, setSearchParams] = useSearchParams();
    const canFilterApproval = isAdmin || isManager;

    const [documents, setDocuments] = useState([]);
    const [departments, setDepartments] = useState([]);
    const [categories, setCategories] = useState([]);
    const [loading, setLoading] = useState(true);
    const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, total: 0 });

    // Filters
    const [search, setSearch] = useState(searchParams.get('search') || '');
    const [categoryId, setCategoryId] = useState(searchParams.get('category_id') || '');
    const [departmentId, setDepartmentId] = useState(searchParams.get('department_id') || '');
    const [approvalStatus, setApprovalStatus] = useState(() => {
        const value = (searchParams.get('approval_status') || 'all').toLowerCase();
        return ['all', 'pending', 'approved', 'rejected'].includes(value) ? value : 'all';
    });
    const [uploadedFrom, setUploadedFrom] = useState(searchParams.get('uploaded_from') || '');
    const [uploadedTo, setUploadedTo] = useState(searchParams.get('uploaded_to') || '');
    const [archived, setArchived] = useState(() => {
        const value = (searchParams.get('archived') || 'no').toLowerCase();
        return ['all', 'yes', 'no'].includes(value) ? value : 'no';
    });
    const [sortBy, setSortBy] = useState(searchParams.get('sort_by') || DEFAULT_SORT_BY);
    const [sortDir, setSortDir] = useState(searchParams.get('sort_dir') || DEFAULT_SORT_DIR);
    const page = parseInt(searchParams.get('page') || '1');

    const queryString = useMemo(() => {
        const params = new URLSearchParams();
        if (search) params.append('search', search);
        if (categoryId) params.append('category_id', categoryId);
        if (departmentId) params.append('department_id', departmentId);
        if (canFilterApproval) params.append('approval_status', approvalStatus);
        if (uploadedFrom) params.append('uploaded_from', uploadedFrom);
        if (uploadedTo) params.append('uploaded_to', uploadedTo);
        if (isAdmin) params.append('archived', archived);
        params.append('sort_by', sortBy);
        params.append('sort_dir', sortDir);
        params.append('page', page.toString());
        params.append('per_page', PAGE_SIZE.toString());
        return params.toString();
    }, [search, categoryId, departmentId, approvalStatus, uploadedFrom, uploadedTo, archived, sortBy, sortDir, page, isAdmin, canFilterApproval]);

    useEffect(() => {
        const fetchMasterData = async () => {
            try {
                const [deptsRes, catsRes] = await Promise.all([
                    api.get('/departments'),
                    api.get('/categories'),
                ]);
                setDepartments(deptsRes.data);
                setCategories(catsRes.data);
            } catch (error) {
                console.error('Error fetching master data:', error);
            }
        };
        fetchMasterData();
    }, []);

    useEffect(() => {
        const fetchDocuments = async () => {
            setLoading(true);
            try {
                const response = await api.get(`/documents?${queryString}`);
                setDocuments(response.data.data || []);
                setPagination({
                    current_page: response.data.current_page,
                    last_page: response.data.last_page,
                    total: response.data.total,
                });
            } catch (error) {
                console.error('Error fetching documents:', error);
            } finally {
                setLoading(false);
            }
        };
        fetchDocuments();
    }, [queryString]);

    const handleSearch = (e) => {
        e.preventDefault();
        const params = new URLSearchParams();
        if (search) params.set('search', search);
        if (categoryId) params.set('category_id', categoryId);
        if (departmentId) params.set('department_id', departmentId);
        if (canFilterApproval) {
            params.set('approval_status', approvalStatus);
        }
        if (uploadedFrom) params.set('uploaded_from', uploadedFrom);
        if (uploadedTo) params.set('uploaded_to', uploadedTo);
        if (isAdmin) {
            params.set('archived', archived);
        }
        params.set('sort_by', sortBy);
        params.set('sort_dir', sortDir);
        params.set('page', '1');
        setSearchParams(params);
    };

    const handleSortChange = (nextSortBy, nextSortDir) => {
        setSortBy(nextSortBy);
        setSortDir(nextSortDir);

        const params = new URLSearchParams(searchParams);
        if (isAdmin) {
            params.set('archived', archived);
        } else {
            params.delete('archived');
        }

        if (canFilterApproval) {
            params.set('approval_status', approvalStatus);
        } else {
            params.delete('approval_status');
        }

        params.set('sort_by', nextSortBy);
        params.set('sort_dir', nextSortDir);
        params.set('page', '1');
        setSearchParams(params);
    };

    const clearFilters = () => {
        setSearch('');
        setCategoryId('');
        setDepartmentId('');
        setApprovalStatus('all');
        setUploadedFrom('');
        setUploadedTo('');
        setArchived('no');
        setSortBy(DEFAULT_SORT_BY);
        setSortDir(DEFAULT_SORT_DIR);
        const nextParams = {
            sort_by: DEFAULT_SORT_BY,
            sort_dir: DEFAULT_SORT_DIR,
            page: '1',
        };

        if (isAdmin) {
            nextParams.archived = 'no';
        }

        if (canFilterApproval) {
            nextParams.approval_status = 'all';
        }

        setSearchParams(nextParams);
    };

    const approvalBadgeClass = (status) => {
        switch ((status || '').toLowerCase()) {
            case 'approved':
                return 'bg-emerald-100 text-emerald-700';
            case 'rejected':
                return 'bg-rose-100 text-rose-700';
            default:
                return 'bg-amber-100 text-amber-700';
        }
    };

    const approvalLabel = (status) => {
        const normalized = (status || '').toLowerCase();

        if (normalized === 'approved') return 'Approved';
        if (normalized === 'rejected') return 'Rejected';
        return 'Pending Approval';
    };

    const filterGridColumns = isAdmin
        ? 'lg:grid-cols-8'
        : canFilterApproval
            ? 'lg:grid-cols-7'
            : 'lg:grid-cols-6';

    const formatFileSize = (bytes) => {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    };

    const formatDate = (dateString) => {
        return new Date(dateString).toLocaleDateString('en-MY', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
        });
    };

    const isExpiredDate = (dateString) => {
        if (!dateString) return false;

        const today = new Date();
        today.setHours(0, 0, 0, 0);

        const value = new Date(dateString);
        value.setHours(0, 0, 0, 0);

        return value < today;
    };

    return (
        <Layout>
            {/* Header */}
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between mb-6">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">Documents</h1>
                    <p className="text-gray-500">
                        {loading
                            ? 'Loading...'
                            : `Showing ${documents.length} of ${pagination.total} documents (Page ${pagination.current_page}/${pagination.last_page})`}
                    </p>
                </div>
                {(isAdmin || isManager) && (
                    <Link
                        to="/documents/upload"
                        className="mt-4 sm:mt-0 inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition"
                    >
                        <span className="mr-2">📤</span> Upload Document
                    </Link>
                )}
            </div>

            {/* Sort Controls */}
            <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-4 mb-6">
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Sort By</label>
                        <select
                            value={sortBy}
                            onChange={(e) => handleSortChange(e.target.value, sortDir)}
                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                        >
                            <option value="name">Name</option>
                            <option value="date">Date</option>
                            <option value="downloads">Downloads</option>
                            <option value="size">Size</option>
                        </select>
                    </div>
                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Direction</label>
                        <select
                            value={sortDir}
                            onChange={(e) => handleSortChange(sortBy, e.target.value)}
                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                        >
                            <option value="asc">Ascending</option>
                            <option value="desc">Descending</option>
                        </select>
                    </div>
                    <div className="text-sm text-gray-500 lg:col-span-2">
                        <span className="inline-flex items-center px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg">
                            Page size: {PAGE_SIZE} documents
                        </span>
                    </div>
                </div>
            </div>

            {/* Filters */}
            <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-4 mb-6">
                <form
                    onSubmit={handleSearch}
                    className={`grid grid-cols-1 sm:grid-cols-2 ${filterGridColumns} gap-4`}
                >
                    <div>
                        <input
                            type="text"
                            placeholder="Title or within PDF"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                        />
                        <p className="text-xs text-gray-400 mt-1">
                            Title, description, or PDF content...
                        </p>
                    </div>
                    <div>
                        <select
                            value={categoryId}
                            onChange={(e) => setCategoryId(e.target.value)}
                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                        >
                            <option value="">All Categories</option>
                            {categories.map((cat) => (
                                <option key={cat.id} value={cat.id}>{cat.title}</option>
                            ))}
                        </select>
                    </div>
                    <div>
                        <select
                            value={departmentId}
                            onChange={(e) => setDepartmentId(e.target.value)}
                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                        >
                            <option value="">All Departments</option>
                            {departments.map((dept) => (
                                <option key={dept.id} value={dept.id}>{dept.name}</option>
                            ))}
                        </select>
                    </div>

                    {canFilterApproval && (
                        <div>
                            <select
                                value={approvalStatus}
                                onChange={(e) => setApprovalStatus(e.target.value)}
                                className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                            >
                                <option value="all">All Approval States</option>
                                <option value="pending">Pending</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                            </select>
                            <p className="text-xs text-gray-400 mt-1">Publishing Approval</p>
                        </div>
                    )}
                    <div>
                        <input
                            type="date"
                            value={uploadedFrom}
                            onChange={(e) => setUploadedFrom(e.target.value)}
                            max={uploadedTo || undefined}
                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                        />
                        <p className="text-xs text-gray-400 mt-1">Upload Date From</p>
                    </div>
                    <div>
                        <input
                            type="date"
                            value={uploadedTo}
                            onChange={(e) => setUploadedTo(e.target.value)}
                            min={uploadedFrom || undefined}
                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                        />
                        <p className="text-xs text-gray-400 mt-1">Upload Date To</p>
                    </div>

                    {isAdmin && (
                        <div>
                            <select
                                value={archived}
                                onChange={(e) => setArchived(e.target.value)}
                                className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                            >
                                <option value="no">Active Only</option>
                                <option value="yes">Archived Only</option>
                                <option value="all">All (Active + Archived)</option>
                            </select>
                            <p className="text-xs text-gray-400 mt-1">Document Status</p>
                        </div>
                    )}

                    <div className="flex space-x-2">
                        <button
                            type="submit"
                            className="flex-1 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition"
                        >
                            Search
                        </button>
                        <button
                            type="button"
                            onClick={clearFilters}
                            className="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition"
                        >
                            Clear
                        </button>
                    </div>
                </form>
            </div>

            {/* Document Table */}
            <div className="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                {loading ? (
                    <div className="flex items-center justify-center py-12">
                        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
                    </div>
                ) : documents.length === 0 ? (
                    <div className="text-center py-12">
                        <p className="text-4xl mb-4">📭</p>
                        <p className="text-gray-500">No documents found</p>
                        <p className="text-sm text-gray-400">Try adjusting your search or filters</p>
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-gray-200">
                            <thead className="bg-gray-50">
                                <tr>
                                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Title</th>
                                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden sm:table-cell">Category</th>
                                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden md:table-cell">Department</th>
                                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden lg:table-cell">Size</th>
                                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden lg:table-cell">Date</th>
                                    <th className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden lg:table-cell">Downloads</th>
                                    <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="bg-white divide-y divide-gray-200">
                                {documents.map((doc) => (
                                    <tr key={doc.id} className="hover:bg-gray-50">
                                        <td className="px-6 py-4">
                                            <div className="flex items-center">
                                                <span className="text-xl mr-3">📄</span>
                                                <div>
                                                    <p className="font-medium text-gray-900">{doc.title}</p>
                                                    <p className="text-sm text-gray-500 hidden sm:block">{doc.uploader?.name}</p>
                                                    <div className="mt-1 flex flex-wrap items-center gap-2">
                                                        {doc.is_archived ? (
                                                            <span className="inline-flex px-2 py-0.5 text-xs font-medium bg-red-100 text-red-700 rounded-full">
                                                                Archived
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex px-2 py-0.5 text-xs font-medium bg-green-100 text-green-700 rounded-full">
                                                                Active
                                                            </span>
                                                        )}

                                                        <span
                                                            className={`inline-flex px-2 py-0.5 text-xs font-medium rounded-full ${approvalBadgeClass(doc.approval_status)}`}
                                                        >
                                                            {approvalLabel(doc.approval_status)}
                                                        </span>

                                                        {doc.expires_at && (
                                                            <span
                                                                className={`inline-flex px-2 py-0.5 text-xs font-medium rounded-full ${
                                                                    isExpiredDate(doc.expires_at)
                                                                        ? 'bg-amber-100 text-amber-700'
                                                                        : 'bg-gray-100 text-gray-700'
                                                                }`}
                                                            >
                                                                Expires: {formatDate(doc.expires_at)}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-6 py-4 hidden sm:table-cell">
                                            <span className="inline-flex px-2 py-1 text-xs font-medium bg-blue-100 text-blue-800 rounded-full">
                                                {doc.category?.title}
                                            </span>
                                        </td>
                                        <td className="px-6 py-4 text-sm text-gray-500 hidden md:table-cell">
                                            {doc.department?.name}
                                        </td>
                                        <td className="px-6 py-4 text-sm text-gray-500 hidden lg:table-cell">
                                            {formatFileSize(doc.file_size)}
                                        </td>
                                        <td className="px-6 py-4 text-sm text-gray-500 hidden lg:table-cell">
                                            {formatDate(doc.created_at)}
                                        </td>
                                        <td className="px-6 py-4 text-sm text-gray-500 hidden lg:table-cell">
                                            {doc.download_count}
                                        </td>
                                        <td className="px-6 py-4 text-right">
                                            <Link
                                                to={`/documents/${doc.id}`}
                                                className="text-blue-600 hover:text-blue-800 font-medium"
                                            >
                                                View
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {/* Pagination */}
                {pagination.last_page > 1 && (
                    <div className="px-6 py-4 border-t border-gray-200 flex items-center justify-between">
                        <p className="text-sm text-gray-500">
                            Page {pagination.current_page} of {pagination.last_page}
                        </p>
                        <div className="flex space-x-2">
                            <button
                                onClick={() => {
                                    const params = new URLSearchParams(searchParams);
                                    params.set('page', (page - 1).toString());
                                    setSearchParams(params);
                                }}
                                disabled={page <= 1}
                                className="px-3 py-1 text-sm border border-gray-300 rounded hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                Previous
                            </button>
                            <button
                                onClick={() => {
                                    const params = new URLSearchParams(searchParams);
                                    params.set('page', (page + 1).toString());
                                    setSearchParams(params);
                                }}
                                disabled={page >= pagination.last_page}
                                className="px-3 py-1 text-sm border border-gray-300 rounded hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                Next
                            </button>
                        </div>
                    </div>
                )}
            </div>
        </Layout>
    );
};

export default DocumentList;
