import { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../context/useAuth';
import Layout from '../components/Layout';
import api from '../services/api';

const Dashboard = () => {
    const { user, isAdmin, isManager } = useAuth();
    const [stats, setStats] = useState({
        total_documents: 0,
        total_downloads: 0,
        downloads_by_category: [],
        downloads_by_department: [],
        top_documents: [],
    });
    const [activities, setActivities] = useState([]);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        const fetchDashboardData = async () => {
            try {
                const [statsResponse, activitiesResponse] = await Promise.all([
                    api.get('/dashboard/stats'),
                    api.get('/dashboard/activities?limit=10'),
                ]);

                setStats(statsResponse.data || {});
                setActivities(Array.isArray(activitiesResponse.data) ? activitiesResponse.data : []);
            } catch (error) {
                console.error('Error fetching dashboard data:', error);
            } finally {
                setLoading(false);
            }
        };

        fetchDashboardData();
    }, []);

    const getRoleBadgeColor = (role) => {
        switch (role) {
            case 'admin':
                return 'bg-red-100 text-red-800 border-red-200';
            case 'manager':
                return 'bg-blue-100 text-blue-800 border-blue-200';
            default:
                return 'bg-gray-100 text-gray-800 border-gray-200';
        }
    };

    const actionLabel = (action) => {
        switch (action) {
            case 'viewed':
                return 'viewed';
            case 'uploaded':
                return 'uploaded';
            case 'updated':
                return 'updated';
            case 'downloaded':
                return 'downloaded';
            case 'deleted':
                return 'deleted';
            default:
                return action || 'performed';
        }
    };

    const actionEmoji = (action) => {
        switch (action) {
            case 'viewed':
                return '👁️';
            case 'uploaded':
                return '📤';
            case 'updated':
                return '✏️';
            case 'downloaded':
                return '⬇️';
            case 'deleted':
                return '🗑️';
            default:
                return '📝';
        }
    };

    const formatDateTime = (dateValue) => {
        if (!dateValue) return '-';

        return new Date(dateValue).toLocaleString('en-MY', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    };

    const categoryChartData = useMemo(
        () => (Array.isArray(stats.downloads_by_category) ? stats.downloads_by_category : []),
        [stats.downloads_by_category],
    );

    const departmentChartData = useMemo(
        () => (Array.isArray(stats.downloads_by_department) ? stats.downloads_by_department : []),
        [stats.downloads_by_department],
    );

    const maxCategoryValue = useMemo(
        () => Math.max(1, ...categoryChartData.map((item) => Number(item.value) || 0)),
        [categoryChartData],
    );

    const maxDepartmentValue = useMemo(
        () => Math.max(1, ...departmentChartData.map((item) => Number(item.value) || 0)),
        [departmentChartData],
    );

    const StatCard = ({ title, value, icon }) => (
        <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
            <div className="flex items-center justify-between">
                <div>
                    <p className="text-sm font-medium text-gray-500">{title}</p>
                    <p className="mt-1 text-3xl font-bold text-gray-900">{loading ? '...' : value}</p>
                </div>
                <div className="text-3xl">{icon}</div>
            </div>
        </div>
    );

    return (
        <Layout>
            <div className="mb-8">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900">Welcome back, {user?.name?.split(' ')[0]}! 👋</h1>
                        <p className="mt-1 text-gray-500">Here&apos;s your document portal overview.</p>
                    </div>
                    <span
                        className={`mt-2 sm:mt-0 inline-flex items-center px-3 py-1 rounded-full text-sm font-medium border ${getRoleBadgeColor(user?.role)}`}
                    >
                        {user?.role?.charAt(0).toUpperCase() + user?.role?.slice(1)}
                    </span>
                </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                <StatCard title="Accessible Documents" value={stats.total_documents ?? 0} icon="📄" />
                <StatCard title="Total Downloads" value={stats.total_downloads ?? 0} icon="⬇️" />
                <StatCard title="Recent Activities" value={activities.length} icon="🕒" />
            </div>

            <div className="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-8">
                <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                    <h2 className="text-lg font-semibold text-gray-900 mb-4">Downloads by Category</h2>
                    {categoryChartData.length === 0 ? (
                        <p className="text-sm text-gray-500">No category download data yet.</p>
                    ) : (
                        <div className="space-y-3">
                            {categoryChartData.map((item) => {
                                const value = Number(item.value) || 0;
                                const percentage = Math.max(2, Math.round((value / maxCategoryValue) * 100));

                                return (
                                    <div key={item.label}>
                                        <div className="flex justify-between text-sm mb-1">
                                            <span className="text-gray-700">{item.label}</span>
                                            <span className="font-medium text-gray-900">{value}</span>
                                        </div>
                                        <div className="w-full bg-gray-100 rounded-full h-2.5">
                                            <div
                                                className="bg-blue-500 h-2.5 rounded-full transition-all"
                                                style={{ width: `${percentage}%` }}
                                            ></div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>

                <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                    <h2 className="text-lg font-semibold text-gray-900 mb-4">Downloads by Department</h2>
                    {departmentChartData.length === 0 ? (
                        <p className="text-sm text-gray-500">No department download data yet.</p>
                    ) : (
                        <div className="space-y-3">
                            {departmentChartData.map((item) => {
                                const value = Number(item.value) || 0;
                                const percentage = Math.max(2, Math.round((value / maxDepartmentValue) * 100));

                                return (
                                    <div key={item.label}>
                                        <div className="flex justify-between text-sm mb-1">
                                            <span className="text-gray-700">{item.label}</span>
                                            <span className="font-medium text-gray-900">{value}</span>
                                        </div>
                                        <div className="w-full bg-gray-100 rounded-full h-2.5">
                                            <div
                                                className="bg-emerald-500 h-2.5 rounded-full transition-all"
                                                style={{ width: `${percentage}%` }}
                                            ></div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            </div>

            <div className="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-8">
                <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                    <h2 className="text-lg font-semibold text-gray-900 mb-4">Recent Activity</h2>
                    {activities.length === 0 ? (
                        <p className="text-sm text-gray-500">No recent activity yet.</p>
                    ) : (
                        <ul className="space-y-4">
                            {activities.map((activity) => (
                                <li key={activity.id} className="flex items-start gap-3">
                                    <div className="text-xl mt-0.5">{actionEmoji(activity.action)}</div>
                                    <div>
                                        <p className="text-sm text-gray-800">
                                            <span className="font-medium">{activity.user?.name || 'System'}</span>{' '}
                                            {actionLabel(activity.action)}{' '}
                                            <span className="font-medium">{activity.document?.title || activity.metadata?.title || 'a document'}</span>
                                        </p>
                                        <p className="text-xs text-gray-500 mt-0.5">{formatDateTime(activity.created_at)}</p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>

                <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                    <h2 className="text-lg font-semibold text-gray-900 mb-4">Top Downloaded Documents</h2>
                    {stats.top_documents?.length ? (
                        <ul className="space-y-3">
                            {stats.top_documents.map((document) => (
                                <li key={document.id} className="flex items-center justify-between text-sm">
                                    <span className="text-gray-700 truncate pr-4">{document.title}</span>
                                    <span className="inline-flex items-center px-2 py-0.5 rounded-full bg-blue-100 text-blue-700 font-medium">
                                        {document.download_count} downloads
                                    </span>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-sm text-gray-500">No documents have been downloaded yet.</p>
                    )}
                </div>
            </div>

            <div className="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <h2 className="text-lg font-semibold text-gray-900 mb-4">Quick Actions</h2>
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <Link
                        to="/documents"
                        className="flex items-center p-4 bg-blue-50 rounded-lg hover:bg-blue-100 transition group"
                    >
                        <span className="text-2xl mr-3">🔍</span>
                        <div>
                            <p className="font-medium text-blue-900">Browse Documents</p>
                            <p className="text-sm text-blue-700">Search and filter all documents</p>
                        </div>
                    </Link>

                    {(isAdmin || isManager) && (
                        <Link
                            to="/documents/upload"
                            className="flex items-center p-4 bg-green-50 rounded-lg hover:bg-green-100 transition group"
                        >
                            <span className="text-2xl mr-3">📤</span>
                            <div>
                                <p className="font-medium text-green-900">Upload Document</p>
                                <p className="text-sm text-green-700">Add a new document</p>
                            </div>
                        </Link>
                    )}

                    <Link
                        to="/profile"
                        className="flex items-center p-4 bg-purple-50 rounded-lg hover:bg-purple-100 transition group"
                    >
                        <span className="text-2xl mr-3">👤</span>
                        <div>
                            <p className="font-medium text-purple-900">My Profile</p>
                            <p className="text-sm text-purple-700">Manage account and password</p>
                        </div>
                    </Link>
                </div>
            </div>
        </Layout>
    );
};

export default Dashboard;
