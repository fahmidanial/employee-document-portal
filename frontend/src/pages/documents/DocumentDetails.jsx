import { useState, useEffect } from 'react';
import { useParams, useNavigate, Link } from 'react-router-dom';
import { useAuth } from '../../context/useAuth';
import Layout from '../../components/Layout';
import api from '../../services/api';

const PREVIEWABLE_TYPES = ['pdf', 'jpg', 'jpeg', 'png'];

const DocumentDetails = () => {
    const { id } = useParams();
    const navigate = useNavigate();
    const { user, isAdmin } = useAuth();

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

        if (!PREVIEWABLE_TYPES.includes((document.file_type || '').toLowerCase())) {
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

    const handleDownload = async () => {
        setDownloading(true);
        try {
            const response = await api.get(`/documents/${id}/download`, {
                responseType: 'blob',
            });

            const url = window.URL.createObjectURL(new Blob([response.data]));
            const link = window.document.createElement('a');
            link.href = url;
            link.setAttribute('download', document.file_name || 'document.pdf');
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
                        <p className="text-sm text-gray-500">File Type</p>
                        <p className="font-medium text-gray-900 uppercase">{document.file_type}</p>
                    </div>
                    <div>
                        <p className="text-sm text-gray-500">File Size</p>
                        <p className="font-medium text-gray-900">{formatFileSize(document.file_size)}</p>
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
