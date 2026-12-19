<nav x-data="{ open: false }" data-notification-url="{{ route('notifications.count') }}" class="bg-white border-b border-gray-100">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}">
                        <x-application-logo class="block h-9 w-auto fill-current text-gray-800" />
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="hidden space-x-8 sm:-my-px sm:ms-10 sm:flex">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        {{ __('Dashboard') }}
                    </x-nav-link>

                    {{-- Browse Projects: visible to all authenticated users --}}
                    <x-nav-link :href="route('projects.index')" :active="request()->routeIs('projects.index')">
                        {{ __('Browse Projects') }}
                    </x-nav-link>

                    @auth
                        @if(auth()->user()->isClient())
                            {{-- Client-only links --}}
                            <x-nav-link :href="route('projects.create')" :active="request()->routeIs('projects.create')">
                                {{ __('Post a Project') }}
                            </x-nav-link>
                            <x-nav-link :href="route('my-projects.index')" :active="request()->routeIs('my-projects.index')">
                                {{ __('My Projects') }}
                            </x-nav-link>
                        @endif

                        @if(auth()->user()->isFreelancer())
                            {{-- Freelancer-only links --}}
                            <x-nav-link :href="route('portfolio.index')" :active="request()->routeIs('portfolio.*')">
                                {{ __('My Portfolio') }}
                            </x-nav-link>
                            <x-nav-link :href="route('freelancer.profile.edit')" :active="request()->routeIs('freelancer.profile.*')">
                                {{ __('My Profile') }}
                            </x-nav-link>
                            <x-nav-link :href="route('saved-searches.index')" :active="request()->routeIs('saved-searches.*')">
                                {{ __('Saved Searches') }}
                            </x-nav-link>
                            <x-nav-link :href="route('recommendations.index')" :active="request()->routeIs('recommendations.*')">
                                {{ __('Recommended') }}
                            </x-nav-link>
                        @endif
                    @endauth
                </div>
            </div>

            <!-- Settings Dropdown -->
            <div class="hidden sm:flex sm:items-center sm:ms-6">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-none transition ease-in-out duration-150">
                            <div>{{ Auth::user()->name }}</div>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            {{ __('Profile') }}
                        </x-dropdown-link>
                        <x-dropdown-link :href="route('profile.reputation')">
                            {{ __('Reputation') }}
                        </x-dropdown-link>
                        @if(auth()->user()->isClient() || auth()->user()->isFreelancer())
                            <x-dropdown-link :href="route('analytics.index')">Analytics</x-dropdown-link>
                            <x-dropdown-link :href="route('risk.index')">Project risk dashboard</x-dropdown-link>
                        @endif
                        @if(auth()->user()->isFreelancer())
                            <x-dropdown-link :href="route('team-invitations.index')">Team invitations</x-dropdown-link>
                        @endif
                        <x-dropdown-link :href="route('messages.index')">Messages</x-dropdown-link>
                        @if(auth()->user()->isFreelancer())
                            <x-dropdown-link :href="route('verification.index')">Verification</x-dropdown-link>
                        @elseif(auth()->user()->isAdmin())
                            <x-dropdown-link :href="route('admin.verification.index')">Verification review queue</x-dropdown-link>
                            <x-dropdown-link :href="route('admin.metrics')">{{ __('Admin Metrics') }}</x-dropdown-link>
                        @endif
                        <x-dropdown-link :href="route('notifications.index')">
                            Notifications
                            <span data-notification-count @if($unreadNotificationCount === 0) hidden @endif class="ml-1 rounded-full bg-indigo-100 px-2 py-0.5 text-xs text-indigo-800">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>

            <x-responsive-nav-link :href="route('projects.index')" :active="request()->routeIs('projects.index')">
                {{ __('Browse Projects') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('profile.reputation')" :active="request()->routeIs('profile.reputation')">
                {{ __('Reputation') }}
            </x-responsive-nav-link>
            @if(auth()->user()->isClient() || auth()->user()->isFreelancer())
                <x-responsive-nav-link :href="route('analytics.index')">Analytics</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('risk.index')">Project risk dashboard</x-responsive-nav-link>
            @endif
            @if(auth()->user()->isFreelancer())
                <x-responsive-nav-link :href="route('team-invitations.index')">Team invitations</x-responsive-nav-link>
            @endif
            <x-responsive-nav-link :href="route('messages.index')" :active="request()->routeIs('messages.*')">Messages</x-responsive-nav-link>
            @if(auth()->user()->isFreelancer())
                <x-responsive-nav-link :href="route('verification.index')" :active="request()->routeIs('verification.*')">Verification</x-responsive-nav-link>
            @elseif(auth()->user()->isAdmin())
                <x-responsive-nav-link :href="route('admin.verification.index')" :active="request()->routeIs('admin.verification.*')">Verification review queue</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('admin.metrics')" :active="request()->routeIs('admin.metrics')">{{ __('Admin Metrics') }}</x-responsive-nav-link>
            @endif
            <x-responsive-nav-link :href="route('notifications.index')" :active="request()->routeIs('notifications.*')">
                Notifications
                <span data-notification-count @if($unreadNotificationCount === 0) hidden @endif class="ml-1 rounded-full bg-indigo-100 px-2 py-0.5 text-xs text-indigo-800">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>
            </x-responsive-nav-link>

            @auth
                @if(auth()->user()->isClient())
                    <x-responsive-nav-link :href="route('projects.create')" :active="request()->routeIs('projects.create')">
                        {{ __('Post a Project') }}
                    </x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('my-projects.index')" :active="request()->routeIs('my-projects.index')">
                        {{ __('My Projects') }}
                    </x-responsive-nav-link>
                @endif

                @if(auth()->user()->isFreelancer())
                    <x-responsive-nav-link :href="route('portfolio.index')" :active="request()->routeIs('portfolio.*')">
                        {{ __('My Portfolio') }}
                    </x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('freelancer.profile.edit')" :active="request()->routeIs('freelancer.profile.*')">
                        {{ __('My Profile') }}
                    </x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('saved-searches.index')" :active="request()->routeIs('saved-searches.*')">
                        {{ __('Saved Searches') }}
                    </x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('recommendations.index')" :active="request()->routeIs('recommendations.*')">
                        {{ __('Recommended') }}
                    </x-responsive-nav-link>
                @endif
            @endauth
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800">{{ Auth::user()->name }}</div>
                <div class="font-medium text-sm text-gray-500">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>