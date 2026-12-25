import type {
  Account, Attendance, AttendanceStats, ChatEntry, Dashboard, Department, Employee, EmployeeSummary, FreeEmployee, Holiday,
  Leave, LeaveForecast, LeaveType, LogEntry, Page, Report, ReportType, ResetCode, Risk, Role, User,
} from '@/types'
import { changes } from '@/format'
import { client } from './client'

type Params = Record<string, string | number | undefined>

async function get<T>(url: string, params?: Params): Promise<T> {
  return (await client.get<T>(url, { params })).data
}

async function data<T>(request: Promise<{ data: { data: T } }>): Promise<T> {
  return (await request).data.data
}

export interface EmployeeForm {
  first_name: string
  last_name: string
  email: string
  phone: string
  employee_code: string
  department_id: number | ''
  position_id: number | ''
  hire_date: string
  salary: number | ''
  status: string
}

export const api = {
  login: async (email: string, password: string) =>
    (await client.post<{ token: string; user: User }>('/auth/login', { email, password })).data,
  logout: () => client.post('/auth/logout'),
  me: () => data<User>(client.get('/auth/me')),
  changePassword: (current_password: string, password: string) => client.put('/auth/password', { current_password, password }),
  resetPassword: (code: string, password: string) => data<{ email: string }>(client.post('/auth/reset-password', { code, password })),

  accounts: (params: Params) => get<Page<Account>>('/users', params),
  account: (id: number) => data<Account>(client.get(`/users/${id}`)),
  createAccount: (form: { name: string; email: string; role: Role; employee_id: number | null }) =>
    data<Account>(client.post('/users', form)),
  updateAccount: (id: number, change: { name?: string; email?: string; role?: Role; employee_id?: number | null; is_active?: boolean }) =>
    data<Account>(client.patch(`/users/${id}`, change)),
  employeesWithoutAccount: () => data<FreeEmployee[]>(client.get('/users/employees-without-account')),
  makeResetCode: (id: number) => data<ResetCode>(client.post(`/users/${id}/reset-code`)),

  log: (params: Params) => get<Page<LogEntry>>('/log', params),

  holidays: (year: number) => data<Holiday[]>(client.get('/holidays', { params: { year } })),
  createHoliday: async (form: { date: string; name: string }) =>
    (await client.post<{ recounted: number }>('/holidays', form)).data.recounted,
  deleteHoliday: async (id: number) => (await client.delete<{ recounted: number }>(`/holidays/${id}`)).data.recounted,

  dashboard: () => data<Dashboard>(client.get('/dashboard')),
  departments: () => data<Department[]>(client.get('/departments')),

  employees: (params: Params) => get<Page<Employee>>('/employees', params),
  employee: (id: number) => get<{ data: Employee; summary: EmployeeSummary }>(`/employees/${id}`),
  createEmployee: (form: EmployeeForm) => data<Employee>(client.post('/employees', form)),
  // Only what was changed in the form: somebody else may have changed the rest since it was opened.
  updateEmployee: (id: number, before: EmployeeForm, form: EmployeeForm) =>
    data<Employee>(client.put(`/employees/${id}`, changes(before, form))),
  risk: (id: number) => data<Risk>(client.get(`/employees/${id}/risk`)),

  attendance: (params: Params) => get<Page<Attendance>>('/attendance', params),
  attendanceStats: async (params: Params) => (await get<{ data: AttendanceStats }>('/attendance/stats', params)).data,
  checkIn: () => data<Attendance>(client.post('/attendance/check-in', {})),
  checkOut: () => data<Attendance>(client.post('/attendance/check-out', {})),
  detectAnomalies: () => data<{ anomalies: number }>(client.post('/attendance/detect-anomalies', {})),

  leaves: (params: Params) => get<Page<Leave>>('/leaves', params),
  createLeave: (form: { type: LeaveType; start_date: string; end_date: string; reason: string }) =>
    data<Leave>(client.post('/leaves', form)),
  decideLeave: (id: number, decision: 'approve' | 'reject') => data<Leave>(client.post(`/leaves/${id}/${decision}`)),
  leaveForecast: () => data<LeaveForecast>(client.get('/leaves/forecast')),

  reports: (page: number) => get<Page<Report>>('/reports', { page }),
  createReport: (form: { type: ReportType; title: string | null; date_from: string; date_to: string }) =>
    data<Report>(client.post('/reports', form)),
  downloadReport: async (id: number) => (await client.get<Blob>(`/reports/${id}/download`, { responseType: 'blob' })).data,

  chat: (mode: 'data' | 'policy', question: string) => data<ChatEntry>(client.post(`/chat/${mode}`, { question })),
  chatHistory: () => data<ChatEntry[]>(client.get('/chat/history')),
}
