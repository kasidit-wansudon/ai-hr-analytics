import { createRouter, createWebHistory } from 'vue-router'
import { token } from '@/api/client'
import { useAuthStore } from '@/stores/auth'

const router = createRouter({
  history: createWebHistory(),
  scrollBehavior: () => ({ top: 0 }),
  routes: [
    { path: '/', component: () => import('@/views/DashboardView.vue'), meta: { title: 'Dashboard' } },
    { path: '/employees', component: () => import('@/views/EmployeeListView.vue'), meta: { title: 'Employees' } },
    { path: '/employees/new', component: () => import('@/views/EmployeeFormView.vue'), meta: { title: 'New employee', admin: true } },
    { path: '/employees/:id(\\d+)', component: () => import('@/views/EmployeeDetailView.vue'), props: (r) => ({ id: Number(r.params.id) }), meta: { title: 'Employee' } },
    { path: '/employees/:id(\\d+)/edit', component: () => import('@/views/EmployeeFormView.vue'), props: (r) => ({ id: Number(r.params.id) }), meta: { title: 'Edit employee', admin: true } },
    { path: '/attendance', component: () => import('@/views/AttendanceView.vue'), meta: { title: 'Attendance' } },
    { path: '/leaves', component: () => import('@/views/LeaveView.vue'), meta: { title: 'Leave' } },
    { path: '/reports', component: () => import('@/views/ReportView.vue'), meta: { title: 'Reports', admin: true } },
    { path: '/holidays', component: () => import('@/views/HolidayView.vue'), meta: { title: 'Public holidays' } },
    { path: '/accounts', component: () => import('@/views/AccountListView.vue'), meta: { title: 'Accounts', admin: true } },
    { path: '/accounts/new', component: () => import('@/views/AccountNewView.vue'), meta: { title: 'New account', admin: true } },
    { path: '/accounts/:id(\\d+)', component: () => import('@/views/AccountView.vue'), props: (r) => ({ id: Number(r.params.id) }), meta: { title: 'Account', admin: true } },
    { path: '/log', component: () => import('@/views/LogView.vue'), meta: { title: 'Log', admin: true } },
    { path: '/password', component: () => import('@/views/PasswordView.vue'), meta: { title: 'Change password' } },
    { path: '/chat', component: () => import('@/views/ChatView.vue'), meta: { title: 'Questions' } },
    { path: '/login', component: () => import('@/views/LoginView.vue'), meta: { title: 'Sign in', public: true } },
    { path: '/reset', component: () => import('@/views/ResetView.vue'), meta: { title: 'New password', public: true } },
    { path: '/:rest(.*)', component: () => import('@/views/NotFoundView.vue'), meta: { title: 'Page not found' } },
  ],
})

router.beforeEach(async (to) => {
  if (to.meta.public) return true
  const auth = useAuthStore()
  try {
    if (!(await auth.restore())) return { path: '/login', query: to.path === '/' ? {} : { next: to.fullPath } }
  } catch {
    if (!token.get()) return '/login' // the token has expired
    return true // the server is away; the page itself says so
  }
  return to.meta.admin && !auth.isAdmin ? '/' : true
})

router.afterEach((to) => {
  document.title = `${String(to.meta.title)} · HR Analytics`
})

export default router
