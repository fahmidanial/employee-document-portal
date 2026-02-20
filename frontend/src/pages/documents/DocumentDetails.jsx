import { useState, useEffect } from 'react';
import { useParams, useNavigate, Link } from 'react-router-dom';
import { useAuth } from '../../context/useAuth';
import Layout from '../../components/Layout';
import api from '../../services/api';

const PREVIEWABLE_TYPES = ['pdf', 'jpg', 'jpeg', 'png'];
const VERSION_UPLOAD_ALLOWED_EXTENSIONS = '.pdf,.docx,.xlsx,.jpg,.jpeg,.png';

const DocumentDetails = () => {
    const { id } = useParams();
    const navigate = useNavigate();
    const { user, isAdmin, isManager } = useAuth();

    const [document, setDocument] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [downloading, setDownloading] = useState(false);
    const [showDeleteModal, setShowDeleteModal] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [previewError, setPreviewError] = useState('');
    const [previewUrl, setPreviewUrl] = useState('');
    const [previewMimeType, setPreviewMimeType] = useState('');
    const [showVersionModal, setShowVersionModal] = useState(false);
    const [versionFile, setVersionFile] = useState(null);
    const [versionChangeNotes, setVersionChangeNotes] = useState('');
    const [versionUploading, setVersionUploading] = useState(false);
    const [versionUploadError, setVersionUploadError] = useState('');
    const [versionDownloadLoadingId, setVersionDownloadLoadingId] = useState(null);
    const [versionPreviewLoadingId, setVersionPreviewLoadingId] = useState(null);
    const [versionDeletingId, setVersionDeletingId] = useState(null);
    const [approvalActionLoading, setApprovalActionLoading] = useState('');
    const [showRejectModal, setShowRejectModal] = useState(false);
    const [rejectionReason, setRejectionReason] = useState('');
    const [rejectionError, setRejectionError] = useState('');

    useEffect(() => {
        const fetchDocument = async () => {
            try {
                const response = await api.get(`/documents/${id}`);
                setDocument(response.data);
            } catch {
                setError('Failed to load document');
            } finally {
                setLoading(false);
            }
        };
        fetchDocument();
    }, [id]);

    useEffect(() => {
        if (!document) return;

        const previewFileType = (document.latest_version?.file_type || document.file_type || '').toLowerCase();

        if (!PREVIEWABLE_TYPES.includes(previewFileType)) {
            setPreviewUrl('');
            setPreviewMimeType('');
            setPreviewError('Preview is not available for this file type. Please download to view the file.');
            return;
        }

        let currentPreviewUrl;
        let isCancelled = false;

        const fetchPreview = async () => {
            setPreviewLoading(true);
            setPreviewError('');

            try {
                const response = await api.get(`/documents/${id}/preview`, {
                    responseType: 'blob',
                });

                const mimeType = response.data?.type || response.headers?.['content-type'] || 'application/octet-stream';
                currentPreviewUrl = window.URL.createObjectURL(response.data);

                if (!isCancelled) {
                    setPreviewMimeType(mimeType);
                    setPreviewUrl(currentPreviewUrl);
                }
            } catch {
                if (!isCancelled) {
                    setPreviewError('Failed to load document preview. You can still download the file.');
                    setPreviewUrl('');
                    setPreviewMimeType('');
                }
            } finally {
                if (!isCancelled) {
                    setPreviewLoading(false);
                }
            }
        };

        fetchPreview();

        return () => {
            isCancelled = true;

            if (currentPreviewUrl) {
                window.URL.revokeObjectURL(currentPreviewUrl);
            }
        };
    }, [document, id]);

    const canEdit = isAdmin || document?.uploaded_by === user?.id;
    const canDelete = isAdmin || document?.uploaded_by === user?.id;
    const canManageVersions = canEdit;

    const approvalStatus = (document?.approval_status || 'pending').toLowerCase();
    const isPendingApproval = approvalStatus === 'pending';
    const isRejected = approvalStatus === 'rejected';
    const canManageApproval = isAdmin && !document?.is_archived;

    const latestVersion = document?.latest_version || null;
    const versions = Array.isArray(document?.versions) ? document.versions : [];

    const handleDownload = async () => {
        setDownloading(true);
        try {
            const response = await api.get(`/documents/${id}/download`, {
                responseType: 'blob',
            });

            const latestFileName = latestVersion?.file_name || document.file_name || 'document.pdf';

            const url = window.URL.createObjectURL(new Blob([response.data]));
            const link = window.document.createElement('a');
            link.href = url;
            link.setAttribute('download', latestFileName);
            window.document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(url);

            // Update download count locally
            setDocument((prev) => ({ ...prev, download_count: prev.download_count + 1 }));
        } catch {
            alert('Download failed');
        } finally {
            setDownloading(false);
        }
    };

    const handleDownloadVersion = async (version) => {
        setVersionDownloadLoadingId(version.id);

        try {
            const response = await api.get(`/documents/${id}/versions/${version.id}/download`, {
                responseType: 'blob',
            });

            const url = window.URL.createObjectURL(new Blob([response.data]));
            const link = window.document.createElement('a');
            link.href = url;
            link.setAttribute('download', version.file_name || `document-v${version.version_number}`);
            window.document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(url);

            setDocument((prev) => ({
                ...prev,
                download_count: (prev?.download_count || 0) + 1,
            }));
        } catch {
            alert('Version download failed');
        } finally {
            setVersionDownloadLoadingId(null);
        }
    };

    const handlePreviewVersion = async (version) => {
        if (!PREVIEWABLE_TYPES.includes((version.file_type || '').toLowerCase())) {
            alert('Preview is not available for this file type.');
            return;
        }

        setVersionPreviewLoadingId(version.id);

        try {
            const response = await api.get(`/documents/${id}/versions/${version.id}/preview`, {
                responseType: 'blob',
            });

            setPreviewUrl((previousUrl) => {
                if (previousUrl) {
                    window.URL.revokeObjectURL(previousUrl);
                }

                return window.URL.createObjectURL(response.data);
            });

            setPreviewMimeType(response.data?.type || response.headers?.['content-type'] || 'application/octet-stream');
            setPreviewError('');
        } catch {
            alert('Version preview failed');
        } finally {
            setVersionPreviewLoadingId(null);
        }
    };

    const handleDeleteVersion = async (version) => {
        const latestVersionId = latestVersion?.id;

        if (latestVersionId === version.id) {
            alert('Latest version cannot be deleted. Upload newer version first.');
            return;
        }

        const confirmed = window.confirm(
            `Delete version v${version.version_number} (${version.file_name})? This action cannot be undone.`
        );

        if (!confirmed) {
            return;
        }

        setVersionDeletingId(version.id);

        try {
            const response = await api.delete(`/documents/${id}/versions/${version.id}`);
            const updatedDocument = response.data?.document;

            if (updatedDocument) {
                setDocument(updatedDocument);
            } else {
                const fallback = await api.get(`/documents/${id}`);
                setDocument(fallback.data);
            }
        } catch (deleteError) {
            alert(deleteError.response?.data?.message || 'Failed to delete version');
        } finally {
            setVersionDeletingId(null);
        }
    };

    const resetVersionModalState = () => {
        setVersionFile(null);
        setVersionChangeNotes('');
        setVersionUploadError('');
        setVersionUploading(false);
    };

    const openVersionModal = () => {
        resetVersionModalState();
        setShowVersionModal(true);
    };

    const closeVersionModal = (forceClose = false) => {
        if (versionUploading && !forceClose) {
            return;
        }

        setShowVersionModal(false);
        resetVersionModalState();
    };

    const handleUploadVersion = async (event) => {
        event.preventDefault();
        setVersionUploadError('');

        if (!versionFile) {
            setVersionUploadError('Please select a file before uploading.');
            return;
        }

        setVersionUploading(true);

        try {
            const payload = new FormData();
            payload.append('file', versionFile);

            if (versionChangeNotes.trim()) {
                payload.append('change_notes', versionChangeNotes.trim());
            }

            const response = await api.post(`/documents/${id}/versions`, payload, {
                headers: {
                    'Content-Type': 'multipart/form-data',
                },
            });

            const updatedDocument = response.data?.document;

            if (updatedDocument) {
                setDocument(updatedDocument);
            } else {
                const fallback = await api.get(`/documents/${id}`);
                setDocument(fallback.data);
            }

            closeVersionModal(true);
        } catch (uploadError) {
            if (uploadError.response?.status === 422) {
                const validationErrors = uploadError.response?.data?.errors || {};
                const firstError = Object.values(validationErrors).flat()?.[0];

                setVersionUploadError(firstError || 'Validation failed while uploading version.');
            } else {
                setVersionUploadError(uploadError.response?.data?.message || 'Failed to upload new version.');
            }
        } finally {
            setVersionUploading(false);
        }
    };

    const handleDelete = async () => {
        setDeleting(true);
        try {
            await api.delete(`/documents/${id}`);
            navigate('/documents');
        } catch {
            alert('Delete failed');
            setDeleting(false);
        }
    };

    const submitApprovalAction = async (action, payload = undefined) => {
        if (!canManageApproval) {
            return;
        }

        setApprovalActionLoading(action);

        try {
            await api.patch(`/documents/${id}/${action}`, payload);

            const refreshed = await api.get(`/documents/${id}`);
            setDocument(refreshed.data);

            if (action === 'reject') {
                setShowRejectModal(false);
                setRejectionReason('');
                setRejectionError('');
            }
        } catch (actionError) {
            const message = actionError.response?.data?.message || 'Failed to update approval status.';

            if (action === 'reject') {
                const validationErrors = actionError.response?.data?.errors || {};
                const firstError = Object.values(validationErrors).flat()?.[0];
                setRejectionError(firstError || message);
            } else {
                alert(message);
            }
        } finally {
            setApprovalActionLoading('');
        }
    };

    const handleApprove = () => {
        void submitApprovalAction('approve');
    };

    const openRejectModal = () => {
        setRejectionReason('');
        setRejectionError('');
        setShowRejectModal(true);
    };

    const closeRejectModal = () => {
        if (approvalActionLoading === 'reject') {
            return;
        }

        setShowRejectModal(false);
        setRejectionReason('');
        setRejectionError('');
    };

    const handleRejectSubmit = (event) => {
        event.preventDefault();

        if (!rejectionReason.trim()) {
            setRejectionError('Rejection reason is required.');
            return;
        }

        void submitApprovalAction('reject', { reason: rejectionReason.trim() });
    };

    const formatFileSize = (bytes) => {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    };

    const formatDate = (dateString) => {
        return new Date(dateString).toLocaleDateString('en-MY', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    };

    const approvalBadgeClass = (status) => {
        switch ((status || '').toLowerCase()) {
            case 'approved':
                return 'bg-emerald-100 text-emerald-700 border-emerald-200';
            case 'rejected':
                return 'bg-rose-100 text-rose-700 border-rose-200';
            default:
                return 'bg-amber-100 text-amber-700 border-amber-200';
        }
    };

    const approvalBadgeLabel = (status) => {
        const normalized = (status || '').toLowerCase();

        if (normalized === 'approved') return 'Approved';
        if (normalized === 'rejected') return 'Rejected';
        return 'Pending Approval';
    };

    const renderPreview = () => {
        if (previewLoading) {
            return (
                <div className="flex items-center justify-center py-16">
                    <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
                </div>
            );
        }

        if (previewError) {
            return <p className="text-sm text-gray-500">{previewError}</p>;
        }

        if (!previewUrl) {
            return <p className="text-sm text-gray-500">No preview available.</p>;
        }

        if (previewMimeType.includes('pdf')) {
            return (
                <iframe
                    src={previewUrl}
                    title="Document Preview"
                    className="w-full h-[560px] rounded-lg border border-gray-200"
                />
            );
        }

        if (previewMimeType.startsWith('image/')) {
            return (
                <div className="bg-gray-50 border border-gray-200 rounded-lg p-4 flex justify-center">
                    <img
                        src={previewUrl}
                        alt={document?.title || 'Document preview'}
                        className="max-h-[560px] w-auto rounded"
                    />
                </div>
            );
        }

        return <p className="text-sm text-gray-500">Preview format is not supported in browser.</p>;
    };

    if (loading) {
        return (
            <Layout>
                <div className="flex items-center justify-center py-12">
                    <div className="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600"></div>
                </div>
            </Layout>
        );
    }

    if (error) {
        return (
            <Layout>
                <div className="text-center py-12">
                    <p className="text-red-600">{error}</p>
                    <Link to="/documents" className="text-blue-600 hover:underline mt-4 inline-block">
                        ← Back to Documents
                    </Link>
                </div>
            </Layout>
        );
    }

    return (
        <Layout>
            {/* Back Link */}
            <Link to="/documents" className="inline-flex items-center text-gray-500 hover:text-gray-700 mb-6">
                ← Back to Documents
            </Link>

            <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-start sm:justify-between mb-6">
                    <div className="flex items-start">
                        <span className="text-4xl mr-4">📄</span>
                        <div>
                            <h1 className="text-2xl font-bold text-gray-900">{document.title}</h1>
                            <p className="text-gray-500">{document.description || 'No description'}</p>
                        </div>
                    </div>
                    <div className="mt-4 sm:mt-0 flex space-x-2">
                        <button
                            onClick={handleDownload}
                            disabled={downloading}
                            className="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition disabled:opacity-50"
                        >
                            {downloading ? 'Downloading...' : '⬇️ Download'}
                        </button>
                        {canManageVersions && (
                            <button
                                onClick={openVersionModal}
                                className="inline-flex items-center px-4 py-2 bg-indigo-100 text-indigo-700 rounded-lg hover:bg-indigo-200 transition"
                            >
                                🆕 New Version
                            </button>
                        )}
                        {canEdit && (
                            <Link
                                to={`/documents/${id}/edit`}
                                className="inline-flex items-center px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition"
                            >
                                ✏️ Edit
                            </Link>
                        )}
                        {canDelete && (
                            <button
                                onClick={() => setShowDeleteModal(true)}
                                className="inline-flex items-center px-4 py-2 bg-red-100 text-red-700 rounded-lg hover:bg-red-200 transition"
                            >
                                🗑️ Delete
                            </button>
                        )}
                    </div>
                </div>

                <div className="mb-6 flex flex-wrap items-center gap-2">
                    <span
                        className={`inline-flex items-center px-3 py-1 text-xs font-medium rounded-full border ${approvalBadgeClass(document.approval_status)}`}
                    >
                        {approvalBadgeLabel(document.approval_status)}
                    </span>

                    {canManageApproval && (
                        <>
                            {!document.is_archived && approvalStatus !== 'approved' && (
                                <button
                                    type="button"
                                    onClick={handleApprove}
                                    disabled={approvalActionLoading === 'approve'}
                                    className="inline-flex items-center px-3 py-1 text-xs font-medium rounded-full bg-emerald-100 text-emerald-700 hover:bg-emerald-200 disabled:opacity-50"
                                >
                                    {approvalActionLoading === 'approve' ? 'Approving...' : '✅ Approve'}
                                </button>
                            )}

                            {!document.is_archived && approvalStatus !== 'rejected' && (
                                <button
                                    type="button"
                                    onClick={openRejectModal}
                                    disabled={approvalActionLoading === 'reject'}
                                    className="inline-flex items-center px-3 py-1 text-xs font-medium rounded-full bg-rose-100 text-rose-700 hover:bg-rose-200 disabled:opacity-50"
                                >
                                    Reject
                                </button>
                            )}
                        </>
                    )}

                    {(isPendingApproval || isRejected) && isManager && document.uploaded_by === user?.id && (
                        <span className="inline-flex items-center px-3 py-1 text-xs font-medium rounded-full bg-blue-50 text-blue-700 border border-blue-100">
                            Waiting for admin approval before publishing
                        </span>
                    )}
                </div>

                {/* Metadata Grid */}
                <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-6">
                    <div>
                        <p className="text-sm text-gray-500">Category</p>
                        <p className="font-medium text-gray-900">{document.category?.title}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">Department</p>
                        <p className="font-medium text-gray-900">{document.department?.name}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">Access Level</p>
                        <p className="font-medium text-gray-900 capitalize">{document.access_level}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">Approval Status</p>
                        <p className="font-medium text-gray-900">{approvalBadgeLabel(document.approval_status)}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">Approved By</p>
                        <p className="font-medium text-gray-900">{document.approved_by?.name || '—'}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">Approved At</p>
                        <p className="font-medium text-gray-900">{document.approved_at ? formatDate(document.approved_at) : '—'}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">Rejected By</p>
                        <p className="font-medium text-gray-900">{document.rejected_by?.name || '—'}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">Rejected At</p>
                        <p className="font-medium text-gray-900">{document.rejected_at ? formatDate(document.rejected_at) : '—'}</p>
                    </div>
                    <div className="sm:col-span-2 lg:col-span-4">
                        <p className="text-sm text-gray-500">Rejection Reason</p>
                        <p className="font-medium text-gray-900 whitespace-pre-line">{document.rejection_reason || '—'}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">File Type</p>
                        <p className="font-medium text-gray-900 uppercase">{latestVersion?.file_type || document.file_type}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">File Size</p>
                        <p className="font-medium text-gray-900">{formatFileSize(latestVersion?.file_size || document.file_size)}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">Current Version</p>
                        <p className="font-medium text-gray-900">
                            v{latestVersion?.version_number || 1}
                        </p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">Downloads</p>
                        <p className="font-medium text-gray-900">{document.download_count}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">Uploaded By</p>
                        <p className="font-medium text-gray-900">{document.uploader?.name}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">Upload Date</p>
                        <p className="font-medium text-gray-900">{formatDate(document.created_at)}</p>
                    </div>
                </div>
            </div>

            <div className="mt-6 bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h2 className="text-lg font-semibold text-gray-900 mb-4">Document Preview</h2>
                {renderPreview()}
            </div>

            <div className="mt-6 bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <div className="flex items-center justify-between mb-4">
                    <h2 className="text-lg font-semibold text-gray-900">Version History</h2>
                    <span className="text-sm text-gray-500">
                        {versions.length} version{versions.length === 1 ? '' : 's'}
                    </span>
                </div>

                {versions.length === 0 ? (
                    <p className="text-sm text-gray-500">No versions available.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-gray-200">
                            <thead className="bg-gray-50">
                                <tr>
                                    <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Version</th>
                                    <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">File</th>
                                    <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden sm:table-cell">Uploaded By</th>
                                    <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden md:table-cell">Date</th>
                                    <th className="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden lg:table-cell">Change Notes</th>
                                    <th className="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Action</th>
                                </tr>
                            </thead>
                            <tbody className="bg-white divide-y divide-gray-200">
                                {versions.map((version) => {
                                    const isDownloadingVersion = versionDownloadLoadingId === version.id;
                                    const isPreviewingVersion = versionPreviewLoadingId === version.id;
                                    const isDeletingVersion = versionDeletingId === version.id;
                                    const previewable = PREVIEWABLE_TYPES.includes((version.file_type || '').toLowerCase());
                                    const isLatest = latestVersion?.id === version.id;

                                    return (
                                        <tr key={version.id}>
                                            <td className="px-4 py-3 text-sm font-medium text-gray-900">
                                                v{version.version_number}
                                                {isLatest && (
                                                    <span className="ml-2 inline-flex px-2 py-0.5 text-xs rounded-full bg-green-100 text-green-700">
                                                        Latest
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-sm text-gray-700">
                                                <p className="font-medium">{version.file_name}</p>
                                                <p className="text-xs text-gray-500 uppercase">
                                                    {version.file_type} • {formatFileSize(version.file_size)}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-sm text-gray-700 hidden sm:table-cell">
                                                {version.uploader?.name || 'System'}
                                            </td>
                                            <td className="px-4 py-3 text-sm text-gray-700 hidden md:table-cell">
                                                {formatDate(version.created_at)}
                                            </td>
                                            <td className="px-4 py-3 text-sm text-gray-600 hidden lg:table-cell max-w-sm">
                                                <span className="line-clamp-2">
                                                    {version.change_notes || '—'}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="inline-flex items-center gap-3">
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDownloadVersion(version)}
                                                        disabled={isDownloadingVersion}
                                                        className="text-blue-600 hover:text-blue-800 text-sm font-medium disabled:opacity-50"
                                                    >
                                                        {isDownloadingVersion ? 'Downloading...' : 'Download'}
                                                    </button>

                                                    {previewable && (
                                                        <button
                                                            type="button"
                                                            onClick={() => handlePreviewVersion(version)}
                                                            disabled={isPreviewingVersion}
                                                            className="text-indigo-600 hover:text-indigo-800 text-sm font-medium disabled:opacity-50"
                                                        >
                                                            {isPreviewingVersion ? 'Loading...' : 'Preview'}
                                                        </button>
                                                    )}

                                                    {canManageVersions && !isLatest && (
                                                        <button
                                                            type="button"
                                                            onClick={() => handleDeleteVersion(version)}
                                                            disabled={isDeletingVersion}
                                                            className="text-red-600 hover:text-red-800 text-sm font-medium disabled:opacity-50"
                                                        >
                                                            {isDeletingVersion ? 'Deleting...' : 'Delete'}
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            {showVersionModal && (
                <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                    <div className="bg-white rounded-xl p-6 max-w-lg w-full mx-4">
                        <h3 className="text-lg font-bold text-gray-900 mb-2">Upload New Version</h3>
                        <p className="text-sm text-gray-500 mb-4">
                            Add a new file for this document. It will become the latest downloadable version.
                        </p>

                        <form onSubmit={handleUploadVersion} className="space-y-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-1">File *</label>
                                <input
                                    type="file"
                                    accept={VERSION_UPLOAD_ALLOWED_EXTENSIONS}
                                    onChange={(event) => setVersionFile(event.target.files?.[0] || null)}
                                    required
                                    className="w-full px-3 py-2 border border-gray-300 rounded-lg"
                                />
                                <p className="text-xs text-gray-400 mt-1">
                                    Allowed: PDF, DOCX, XLSX, JPG, JPEG, PNG (max 10MB).
                                </p>
                            </div>

                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-1">Change Notes</label>
                                <textarea
                                    rows={3}
                                    value={versionChangeNotes}
                                    onChange={(event) => setVersionChangeNotes(event.target.value)}
                                    placeholder="Describe what's changed in this version"
                                    className="w-full px-3 py-2 border border-gray-300 rounded-lg"
                                />
                            </div>

                            {versionUploadError && (
                                <div className="p-3 bg-red-50 border border-red-200 rounded text-sm text-red-700">
                                    {versionUploadError}
                                </div>
                            )}

                            <div className="flex justify-end gap-3">
                                <button
                                    type="button"
                                    onClick={closeVersionModal}
                                    disabled={versionUploading}
                                    className="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 disabled:opacity-50"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={versionUploading}
                                    className="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 disabled:opacity-50"
                                >
                                    {versionUploading ? 'Uploading...' : 'Upload Version'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {showRejectModal && (
                <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                    <div className="bg-white rounded-xl p-6 max-w-lg w-full mx-4">
                        <h3 className="text-lg font-bold text-gray-900 mb-2">Reject Document</h3>
                        <p className="text-sm text-gray-500 mb-4">
                            Provide a reason so the uploader can fix and resubmit this document.
                        </p>

                        <form onSubmit={handleRejectSubmit} className="space-y-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 mb-1">Reason *</label>
                                <textarea
                                    rows={4}
                                    value={rejectionReason}
                                    onChange={(event) => setRejectionReason(event.target.value)}
                                    placeholder="Explain why this document is rejected"
                                    className="w-full px-3 py-2 border border-gray-300 rounded-lg"
                                    required
                                />
                            </div>

                            {rejectionError && (
                                <div className="p-3 bg-red-50 border border-red-200 rounded text-sm text-red-700">
                                    {rejectionError}
                                </div>
                            )}

                            <div className="flex justify-end gap-3">
                                <button
                                    type="button"
                                    onClick={closeRejectModal}
                                    disabled={approvalActionLoading === 'reject'}
                                    className="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 disabled:opacity-50"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={approvalActionLoading === 'reject'}
                                    className="px-4 py-2 bg-rose-600 text-white rounded-lg hover:bg-rose-700 disabled:opacity-50"
                                >
                                    {approvalActionLoading === 'reject' ? 'Rejecting...' : 'Reject Document'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Delete Confirmation Modal */}
            {showDeleteModal && (
                <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                    <div className="bg-white rounded-xl p-6 max-w-md w-full mx-4">
                        <h3 className="text-lg font-bold text-gray-900 mb-2">Delete Document?</h3>
                        <p className="text-gray-500 mb-6">
                            Are you sure you want to delete "{document.title}"? This action cannot be undone.
                        </p>
                        <div className="flex justify-end space-x-3">
                            <button
                                onClick={() => setShowDeleteModal(false)}
                                className="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200"
                            >
                                Cancel
                            </button>
                            <button
                                onClick={handleDelete}
                                disabled={deleting}
                                className="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 disabled:opacity-50"
                            >
                                {deleting ? 'Deleting...' : 'Delete'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </Layout>
    );
};

export default DocumentDetails;
