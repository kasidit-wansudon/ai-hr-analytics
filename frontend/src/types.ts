// The answers of the backend, see backend/app/Http/Resources.

export type Role = 'admin' | 'manager' | 'employee'

export interface User {
  id: number
  name: string
  email: string
  role: Role
  employee_id: number | null
  /** Who changed the address since this session began. */
  email_changed_by?: string | null
}

export interface Account {
  id: number
  name: string
  email: string
  role: Role
  is_active: boolean
  employee: { id: number; name: string; has_left: boolean } | null
  is_self: boolean
}

export interface FreeEmployee {
  id: number
  name: string
  code: string
  email: string
}

export interface ResetCode {
  code: string
  expires_at: string
}

export interface LogEntry {
  id: number
  action: string
  by: string
  about: string
  at: string
  /** Empty array when there are none. */
  details: Record<string, string | number | null> | []
}

export interface Holiday {
  id: number
  date: string
  name: string
}

export interface Position {
  id: number
  title: string
  level: string
}

export interface Department {
  id: number
  name: string
  code: string
  manager: string | null
  employees_count: number
  positions: Position[]
}

export type EmployeeStatus = 'active' | 'resigned' | 'terminated'

export interface Employee {
  id: number
  employee_code: string
  first_name: string
  last_name: string
  full_name: string
  email: string
  phone: string | null
  department: { id: number; name: string }
  position: Position
  hire_date: string
  resign_date: string | null
  status: EmployeeStatus
  /** Missing when the user may not see it. */
  salary?: number
  can_view_risk: boolean
}

export interface EmployeeSummary {
  attendance_90_days: { present: number; late: number; absent: number }
  /** Days by type; an empty array when there are none. */
  leave_this_year: Record<string, number> | []
}

export interface Risk {
  risk_score: number
  risk_level: 'low' | 'medium' | 'high'
  factors: Record<string, number> | []
}

export interface Person {
  id: number
  name: string
}

export interface Attendance {
  id: number
  employee: Person
  date: string
  check_in: string | null
  check_out: string | null
  hours_worked: number | null
  status: 'present' | 'late' | 'absent'
  is_anomaly: boolean
}

export interface AttendanceDay {
  date: string
  rate: number
  anomalies: number
}

export interface AttendanceStats {
  date_from: string
  date_to: string
  attendance_rate: number | null
  late_days: number
  absent_days: number
  anomalies: number
  by_day: AttendanceDay[]
}

export type LeaveType = 'annual' | 'sick' | 'personal' | 'parental'

export interface Leave {
  id: number
  employee: Person
  type: LeaveType
  start_date: string
  end_date: string
  days: number
  reason: string
  status: 'pending' | 'approved' | 'rejected'
  decided_by: string | null
  can_decide: boolean
}

export interface LeaveForecast {
  months: { month: string; days: number }[]
  predicted_days: number
  confidence: number
}

export type ReportType = 'attendance' | 'leave' | 'turnover' | 'department' | 'comprehensive'

export interface Report {
  id: number
  title: string
  type: ReportType
  date_from: string
  date_to: string
  created_at: string
}

export interface ChatEntry {
  question: string
  answer: string
  sources: string[]
  asked_at: string
}

export interface Dashboard {
  headcount: number
  attendance_rate: number | null
  pending_leaves: number
  departments: Record<string, number> | []
  attendance_by_day: AttendanceDay[]
  risk_levels: { low: number; medium: number; high: number } | null
}

export interface Page<T> {
  data: T[]
  meta: { current_page: number; last_page: number; total: number }
}
