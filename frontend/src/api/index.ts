import type {
  Attendance, AttendanceStats, ChatEntry, Dashboard, Department, Employee, EmployeeSummary, Leave, LeaveForecast,
  LeaveType, Page, Report, ReportType, Risk, User,
} from '@/types'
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

  dashboard: () => data<Dashboard>(client.get('/dashboard')),
  departments: () => data<Department[]>(client.get('/departments')),

  employees: (params: Params) => get<Page<Employee>>('/employees', params),
  employee: (id: number) => get<{ data: Employee; summary: EmployeeSummary }>(`/employees/${id}`),
  createEmployee: (form: EmployeeForm) => data<Employee>(client.post('/employees', form)),
  updateEmployee: (id: number, form: EmployeeForm) => data<Employee>(client.put(`/employees/${id}`, form)),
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
