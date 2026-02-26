import { Link, useNavigate } from 'react-router-dom';
import { useState } from 'react';
import { useAuth } from '../context/useAuth';

const Navbar = () => {
    const { user, logout } = useAuth();
    const [dropdownOpen, setDropdownOpen] = useState(false);
    const navigate = useNavigate();

    const handleLogout = async () => {
        await logout();
        navigate('/login');
    };

    const getRoleBadgeColor = (role) => {
        switch (role) {
            case 'admin': return 'bg-red-100 text-red-800';
            case 'manager': return 'bg-blue-100 text-blue-800';
            default: return 'bg-gray-100 text-gray-800';
        }
    };

    return (
        <nav className="bg-white shadow-sm border-b border-gray-200">
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div className="flex justify-between h-16">
                    {/* Logo & Links */}
                    <div className="flex items-center">
                        <Link to="/dashboard" className="flex items-center">
                            <span className="text-xl font-bold text-blue-600">📄 DocPortal</span>
                        </Link>
                        <div className="hidden sm:ml-8 sm:flex sm:space-x-4">
                            <Link
                                to="/dashboard"
                                className="px-3 py-2 rounded-md text-sm font-medium text-gray-700 hover:text-blue-600 hover:bg-gray-50"
                            >
                                Dashboard
                            </Link>
                            <Link
                                to="/documents"
                                className="px-3 py-2 rounded-md text-sm font-medium text-gray-700 hover:text-blue-600 hover:bg-gray-50"
                            >
                                Documents
                            </Link>
                            {user?.role === 'admin' && (
                                <>
                                    <Link
                                        to="/admin/categories"
                                        className="px-3 py-2 rounded-md text-sm font-medium text-gray-700 hover:text-blue-600 hover:bg-gray-50"
                                    >
                                        Categories
                                    </Link>
                                    <Link
                                        to="/admin/users"
                                        className="px-3 py-2 rounded-md text-sm font-medium text-gray-700 hover:text-blue-600 hover:bg-gray-50"
                                    >
                                        Users
                                    </Link>
                                </>
                            )}
                            <Link
                                to="/profile"
                                className="px-3 py-2 rounded-md text-sm font-medium text-gray-700 hover:text-blue-600 hover:bg-gray-50"
                            >
                                Profile
                            </Link>
                        </div>
                    </div>

                    {/* User Dropdown */}
                    <div className="flex items-center">
                        <div className="relative">
                            <button
                                onClick={() => setDropdownOpen(!dropdownOpen)}
                                className="flex items-center space-x-3 px-3 py-2 rounded-md hover:bg-gray-50 focus:outline-none"
                            >
                                <div className="text-right hidden sm:block">
                                    <p className="text-sm font-medium text-gray-700">{user?.name}</p>
                                    <span className={`text-xs px-2 py-0.5 rounded-full ${getRoleBadgeColor(user?.role)}`}>
                                        {user?.role?.charAt(0).toUpperCase() + user?.role?.slice(1)}
                                    </span>
                                </div>
                                <div className="w-8 h-8 bg-blue-600 rounded-full flex items-center justify-center text-white font-medium">
                                    {user?.name?.charAt(0).toUpperCase()}
                                </div>
                                <svg className="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            {dropdownOpen && (
                                <div className="absolute right-0 mt-2 w-48 bg-white rounded-md shadow-lg py-1 z-50 border border-gray-200">
                                    <div className="px-4 py-2 border-b border-gray-100 sm:hidden">
                                        <p className="text-sm font-medium text-gray-700">{user?.name}</p>
                                        <span className={`text-xs px-2 py-0.5 rounded-full ${getRoleBadgeColor(user?.role)}`}>
                                            {user?.role?.charAt(0).toUpperCase() + user?.role?.slice(1)}
                                        </span>
                                    </div>
                                    <Link
                                        to="/dashboard"
                                        className="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 sm:hidden"
                                        onClick={() => setDropdownOpen(false)}
                                    >
                                        Dashboard
                                    </Link>
                                    <Link
                                        to="/documents"
                                        className="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 sm:hidden"
                                        onClick={() => setDropdownOpen(false)}
                                    >
                                        Documents
                                    </Link>
                                    {user?.role === 'admin' && (
                                        <>
                                            <Link
                                                to="/admin/categories"
                                                className="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50"
                                                onClick={() => setDropdownOpen(false)}
                                            >
                                                Categories
                                            </Link>
                                            <Link
                                                to="/admin/users"
                                                className="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50"
                                                onClick={() => setDropdownOpen(false)}
                                            >
                                                Users
                                            </Link>
                                        </>
                                    )}
                                    <Link
                                        to="/profile"
                                        className="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50"
                                        onClick={() => setDropdownOpen(false)}
                                    >
                                        Profile
                                    </Link>
                                    <button
                                        onClick={handleLogout}
                                        className="block w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-red-50"
                                    >
                                        Logout
                                    </button>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </nav>
    );
};

export default Navbar;
