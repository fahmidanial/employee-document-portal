import { useState, useEffect, useRef } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../../context/useAuth';
import Layout from '../../components/Layout';
import api from '../../services/api';

const ALLOWED_TYPES = {
    'application/pdf': 'PDF',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'DOCX',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'XLSX',
    'image/jpeg': 'JPG',
    'image/png': 'PNG',
};

const ALLOWED_EXTENSIONS = '.pdf,.docx,.xlsx,.jpg,.jpeg,.png';
const MAX_FILE_SIZE = 10 * 1024 * 1024; // 10 MB
const MAX_FILES_PER_BATCH = 10;

const formatFileSize = (bytes) => {
    if (bytes === 0) return '0 Bytes';
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
};

const buildFileIcon = (fileName) => {
    const ext = fileName.split('.').pop().toLowerCase();
    const icons = {
        pdf: '📄',
        docx: '📝',
        xlsx: '📊',
        jpg: '🖼️',
        jpeg: '🖼️',
        png: '🖼️',
    };

    return icons[ext] || '📁';
};

const DocumentUpload = () => {
    const { user, isAdmin } = useAuth();
    const navigate = useNavigate();
    const fileInputRef = useRef(null);

    const [departments, setDepartments] = useState([]);
    const [categories, setCategories] = useState([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [fieldErrors, setFieldErrors] = useState({});
    const [successMessage, setSuccessMessage] = useState('');
    const [selectedFiles, setSelectedFiles] = useState([]);
    const [fileError, setFileError] = useState('');
    const [dragActive, setDragActive] = useState(false);

    const [formData, setFormData] = useState({
        title: '',
        description: '',
        category_id: '',
        department_id: user?.department_id || '',
        access_level: 'public',
        expires_at: '',
    });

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

    const backendFileErrors = Object.entries(fieldErrors)
        .filter(([key]) => key === 'files' || key.startsWith('files.'))
        .flatMap(([, messages]) => messages || []);

    const validateSingleFile = (candidateFile) => {
        if (!candidateFile) {
            return 'File is missing.';
        }

        if (!Object.keys(ALLOWED_TYPES).includes(candidateFile.type)) {
            return `Unsupported file type. Allowed: ${Object.values(ALLOWED_TYPES).join(', ')}`;
        }

        if (candidateFile.size > MAX_FILE_SIZE) {
            return `File size (${formatFileSize(candidateFile.size)}) exceeds the 10 MB limit.`;
        }

        return '';
    };

    const addFiles = (incomingFiles) => {
        const incoming = Array.from(incomingFiles || []);

        if (incoming.length === 0) {
            return;
        }

        const remainingSlots = MAX_FILES_PER_BATCH - selectedFiles.length;

        if (remainingSlots <= 0) {
            setFileError(`You can upload up to ${MAX_FILES_PER_BATCH} files in one batch.`);
            return;
        }

        const accepted = [];
        const rejectedMessages = [];

        incoming.forEach((candidateFile, index) => {
            if (index >= remainingSlots) {
                rejectedMessages.push(`${candidateFile.name}: exceeds ${MAX_FILES_PER_BATCH}-file limit.`);
                return;
            }

            const validationError = validateSingleFile(candidateFile);
            if (validationError) {
                rejectedMessages.push(`${candidateFile.name}: ${validationError}`);
                return;
            }

            accepted.push({
                id: `${candidateFile.name}-${candidateFile.size}-${candidateFile.lastModified}-${Math.random().toString(36).slice(2)}`,
                file: candidateFile,
            });
        });

        if (accepted.length > 0) {
            setSelectedFiles((prev) => [...prev, ...accepted]);
        }

        setFileError(rejectedMessages.join(' '));

        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    const handleFileInputChange = (e) => {
        addFiles(e.target.files);
    };

    const handleDrag = (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (e.type === 'dragenter' || e.type === 'dragover') {
            setDragActive(true);
        } else if (e.type === 'dragleave') {
            setDragActive(false);
        }
    };

    const handleDrop = (e) => {
        e.preventDefault();
        e.stopPropagation();
        setDragActive(false);

        addFiles(e.dataTransfer.files);
    };

    const removeFile = (fileId) => {
        setSelectedFiles((prev) => prev.filter((entry) => entry.id !== fileId));
        setFileError('');
    };

    const clearFiles = () => {
        setSelectedFiles([]);
        setFileError('');
        if (fileInputRef.current) fileInputRef.current.value = '';
    };

    const handleChange = (e) => {
        const { name, value } = e.target;
        setFormData((prev) => ({ ...prev, [name]: value }));
        if (fieldErrors[name]) {
            setFieldErrors((prev) => {
                const copy = { ...prev };
                delete copy[name];
                return copy;
            });
        }
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setError('');
        setFieldErrors({});
        setSuccessMessage('');

        if (selectedFiles.length === 0) {
            setFileError('Please select at least one valid file to upload.');
            return;
        }

        setFileError('');
        setLoading(true);

        try {
            const payload = new FormData();

            payload.append('title', formData.title);

            if (formData.description) {
                payload.append('description', formData.description);
            }

            payload.append('category_id', formData.category_id);

            if (formData.department_id) {
                payload.append('department_id', formData.department_id);
            }

            payload.append('access_level', formData.access_level);

            if (formData.expires_at) {
                payload.append('expires_at', formData.expires_at);
            }

            selectedFiles.forEach((entry) => {
                payload.append('files[]', entry.file);
            });

            const response = await api.post('/documents/bulk', payload, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });

            const uploadedCount = Number(response.data?.count) || selectedFiles.length;

            setSuccessMessage(
                `✅ ${uploadedCount} document${uploadedCount === 1 ? '' : 's'} uploaded successfully! Redirecting...`
            );

            setTimeout(() => {
                navigate('/documents');
            }, 2000);
        } catch (err) {
            if (err.response?.status === 422 && err.response?.data?.errors) {
                setFieldErrors(err.response.data.errors);
                setError('Please fix the validation errors below.');
            } else {
                setError(err.response?.data?.message || 'Failed to upload documents');
            }
        } finally {
            setLoading(false);
        }
    };

    return (
        <Layout>
            <div className="max-w-2xl mx-auto">
                {/* Header */}
                <div className="mb-6">
                    <h1 className="text-2xl font-bold text-gray-900">Upload Document</h1>
                    <p className="text-gray-500">Add new document(s) to the portal — up to {MAX_FILES_PER_BATCH} files per batch</p>
                    {!isAdmin && (
                        <p className="mt-2 text-xs text-amber-700 bg-amber-50 border border-amber-100 rounded-lg px-3 py-2 inline-flex">
                            Your upload will be pending approval before it is published to employees.
                        </p>
                    )}
                </div>

                {/* Success Message */}
                {successMessage && (
                    <div className="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                        <p className="text-green-600">{successMessage}</p>
                    </div>
                )}

                {/* Error Message */}
                {error && (
                    <div className="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                        <p className="text-red-600">{error}</p>
                    </div>
                )}

                {/* Form */}
                <form onSubmit={handleSubmit} className="bg-white rounded-xl shadow-sm border border-gray-100 p-6 space-y-6">
                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Title *</label>
                        <input
                            type="text"
                            name="title"
                            value={formData.title}
                            onChange={handleChange}
                            required
                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                            placeholder="Enter document title"
                        />
                        {fieldErrors.title && (
                            <p className="mt-1 text-sm text-red-600">{fieldErrors.title[0]}</p>
                        )}
                    </div>

                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Description</label>
                        <textarea
                            name="description"
                            value={formData.description}
                            onChange={handleChange}
                            rows={3}
                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                            placeholder="Enter document description"
                        />
                        {fieldErrors.description && (
                            <p className="mt-1 text-sm text-red-600">{fieldErrors.description[0]}</p>
                        )}
                    </div>

                    {/* File Upload Zone */}
                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Files *</label>
                        <div
                            onDragEnter={handleDrag}
                            onDragLeave={handleDrag}
                            onDragOver={handleDrag}
                            onDrop={handleDrop}
                            onClick={() => fileInputRef.current?.click()}
                            className={`relative border-2 border-dashed rounded-lg p-6 text-center cursor-pointer transition-colors ${dragActive
                                ? 'border-blue-500 bg-blue-50'
                                : selectedFiles.length > 0
                                    ? 'border-green-300 bg-green-50'
                                    : fileError
                                        ? 'border-red-300 bg-red-50'
                                        : 'border-gray-300 hover:border-gray-400 hover:bg-gray-50'
                                }`}
                        >
                            <input
                                ref={fileInputRef}
                                type="file"
                                accept={ALLOWED_EXTENSIONS}
                                multiple
                                onChange={handleFileInputChange}
                                className="hidden"
                            />

                            {selectedFiles.length > 0 ? (
                                <div className="space-y-3 text-left">
                                    <div className="flex items-center justify-between">
                                        <p className="text-sm font-medium text-gray-800">
                                            {selectedFiles.length} file{selectedFiles.length === 1 ? '' : 's'} selected
                                        </p>
                                        <button
                                            type="button"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                clearFiles();
                                            }}
                                            className="text-xs text-red-600 hover:text-red-700"
                                        >
                                            Clear all
                                        </button>
                                    </div>

                                    <div className="space-y-2">
                                        {selectedFiles.map((entry) => (
                                            <div
                                                key={entry.id}
                                                className="bg-white border border-green-100 rounded-lg p-3 flex items-center gap-3"
                                            >
                                                <div className="flex items-center min-w-0 flex-1 gap-3">
                                                    <span className="text-xl">{buildFileIcon(entry.file.name)}</span>
                                                    <div className="min-w-0">
                                                        <p className="text-sm font-medium text-gray-900 truncate">{entry.file.name}</p>
                                                        <p className="text-xs text-gray-500">{formatFileSize(entry.file.size)}</p>
                                                    </div>
                                                </div>

                                                <button
                                                    type="button"
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        removeFile(entry.id);
                                                    }}
                                                    className="px-2 py-1 text-xs text-red-600 hover:text-red-700"
                                                >
                                                    Remove
                                                </button>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ) : (
                                <>
                                    <div className="text-4xl mb-2">📂</div>
                                    <p className="text-sm text-gray-600">
                                        <span className="font-semibold text-blue-600">Click to browse</span> or drag and drop your files here
                                    </p>
                                    <p className="text-xs text-gray-400 mt-1">
                                        Supported: PDF, DOCX, XLSX, JPG, PNG — Max 10 MB each, up to {MAX_FILES_PER_BATCH} files
                                    </p>
                                </>
                            )}
                        </div>

                        {fileError && (
                            <p className="mt-1 text-sm text-red-600">{fileError}</p>
                        )}
                        {backendFileErrors.map((message, index) => (
                            <p key={`${message}-${index}`} className="mt-1 text-sm text-red-600">{message}</p>
                        ))}
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Category *</label>
                            <select
                                name="category_id"
                                value={formData.category_id}
                                onChange={handleChange}
                                required
                                className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                            >
                                <option value="">Select Category</option>
                                {categories.map((cat) => (
                                    <option key={cat.id} value={cat.id}>{cat.title}</option>
                                ))}
                            </select>
                            {fieldErrors.category_id && (
                                <p className="mt-1 text-sm text-red-600">{fieldErrors.category_id[0]}</p>
                            )}
                        </div>

                        <div>
                            <label className="block text-sm font-medium text-gray-700 mb-1">Department *</label>
                            <select
                                name="department_id"
                                value={formData.department_id}
                                onChange={handleChange}
                                required
                                disabled={!isAdmin && user?.department_id}
                                className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none disabled:bg-gray-100"
                            >
                                <option value="">Select Department</option>
                                {departments.map((dept) => (
                                    <option key={dept.id} value={dept.id}>{dept.name}</option>
                                ))}
                            </select>
                            {fieldErrors.department_id && (
                                <p className="mt-1 text-sm text-red-600">{fieldErrors.department_id[0]}</p>
                            )}
                        </div>
                    </div>

                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Access Level *</label>
                        <select
                            name="access_level"
                            value={formData.access_level}
                            onChange={handleChange}
                            required
                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                        >
                            <option value="public">Public (Everyone)</option>
                            <option value="department">Department Only</option>
                            <option value="private">Private</option>
                        </select>
                        {fieldErrors.access_level && (
                            <p className="mt-1 text-sm text-red-600">{fieldErrors.access_level[0]}</p>
                        )}
                    </div>

                    <div>
                        <label className="block text-sm font-medium text-gray-700 mb-1">Expiry Date</label>
                        <input
                            type="date"
                            name="expires_at"
                            value={formData.expires_at}
                            onChange={handleChange}
                            min={new Date().toISOString().split('T')[0]}
                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none"
                        />
                        <p className="text-xs text-gray-400 mt-1">Optional. Document will be auto-archived after this date.</p>
                        {fieldErrors.expires_at && (
                            <p className="mt-1 text-sm text-red-600">{fieldErrors.expires_at[0]}</p>
                        )}
                    </div>

                    {/* Buttons */}
                    <div className="flex justify-end space-x-3">
                        <button
                            type="button"
                            onClick={() => navigate('/documents')}
                            className="px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={loading}
                            className="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition disabled:opacity-50"
                        >
                            {loading ? 'Uploading...' : 'Upload Documents'}
                        </button>
                    </div>
                </form>
            </div>
        </Layout>
    );
};

export default DocumentUpload;
