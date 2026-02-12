import { useState, useEffect } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import Layout from '../components/Layout';
import api from '../services/api';

const Dashboard = () => {
    const { user, isAdmin, isManager } = useAuth();
    const [stats, setStats] = useState({ total: 0, departments: 0, categories: 0 });
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        const fetchStats = async () => {
            try {
                const [docsRes, deptsRes, catsRes] = await Promise.all([
                    api.get('/documents?per_page=all'),
                    api.get('/departments'),
                    api.get('/categories'),
                ]);

                setStats({
                    total: Array.isArray(docsRes.data) ? docsRes.data.length : docsRes.data.data?.length || 0,
                    departments: deptsRes.data.length,
                    categories: catsRes.data.length,
                });
            } catch (error) {
                console.error('Error fetching stats:', error);
            } finally {
                setLoading(false);
            }
        };

        fetchStats();
    }, []);

    const getRoleBadgeColor = (role) => {
        switch (role) {
            case 'admin': return 'bg-red-100 text-red-800 border-red-200';
            case 'manager': return 'bg-blue-100 text-blue-800 border-blue-200';
            default: return 'bg-gray-100 text-gray-800 border-gray-200';
        }
    };

    const StatCard = ({ title, value, icon, color }) => (
        <div className={`bg-white rounded-xl shadow-sm border border-gray-100 p-6 ${color}`}>
            <div className="flex items-center justify-between">
                <div>
                    <p className="text-sm font-medium text-gray-500">{title}</p>
                    <p className="mt-1 text-3xl font-bold text-gray-900">
                        {loading ? '...' : value}
                    </p>
                </div>
                <div className="text-3xl">{icon}</div>
            </div>
        </div>
    );

    return (
        <Layout>
            {/* Welcome Header */}
            <div className="mb-8">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900">
                            Welcome back, {user?.name?.split(' ')[0]}! 👋
                        </h1>
                        <p className="mt-1 text-gray-500">
                            Here's what's happening with your documents today.
                        </p>
                    </div>
                    <span className={`mt-2 sm:mt-0 inline-flex items-center px-3 py-1 rounded-full text-sm font-medium border ${getRoleBadgeColor(user?.role)}`}>
                        {user?.role?.charAt(0).toUpperCase() + user?.role?.slice(1)}
                    </span>
                </div>
            </div>

            {/* Stats Grid */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                <StatCard
                    title="Accessible Documents"
                    value={stats.total}
                    icon="📄"
                />
                <StatCard
                    title="Departments"
                    value={stats.departments}
                    icon="🏢"
                />
                <StatCard
                    title="Categories"
                    value={stats.categories}
                    icon="📁"
                />
            </div>

            {/* Quick Actions */}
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
                        to="/documents?department_id=1"
                        className="flex items-center p-4 bg-purple-50 rounded-lg hover:bg-purple-100 transition group"
                    >
                        <span className="text-2xl mr-3">🏢</span>
                        <div>
                            <p className="font-medium text-purple-900">My Department</p>
                            <p className="text-sm text-purple-700">View department documents</p>
                        </div>
                    </Link>
                </div>
            </div>
        </Layout>
    );
};

export default Dashboard;
