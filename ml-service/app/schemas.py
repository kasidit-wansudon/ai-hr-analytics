"""Requests and answers of the service."""

from datetime import date
from typing import Literal

from pydantic import BaseModel, Field

HourMinute = Field(pattern=r"^([01]\d|2[0-3]):[0-5]\d$", description="HH:MM")


class EmployeeFeatures(BaseModel):
    """What the turnover score is made of."""

    tenure_months: int = Field(ge=0)
    salary: float | None = Field(
        default=None, gt=0, description="Yearly salary; leave out if the reader may not know it"
    )
    absence_rate: float = Field(ge=0, le=1)
    performance_score: float | None = Field(
        default=None, ge=0, le=5, description="Leave out if nobody measured it"
    )
    department: str = ""
    recent_leave_days: int = Field(ge=0, description="Leave days in the last 3 months")


class TurnoverPrediction(BaseModel):
    """Score of one employee."""

    risk_score: float = Field(ge=0, le=1)
    risk_level: Literal["low", "medium", "high"]
    factors: dict[str, float] = Field(
        description="What moves the score away from a typical employee; positive means more risk"
    )


class TurnoverBatchRequest(BaseModel):
    """Employees to score."""

    employees: list[EmployeeFeatures] = Field(max_length=5000)


class TurnoverBatchResponse(BaseModel):
    """Scores in the order of the request."""

    predictions: list[TurnoverPrediction]


class AttendanceRecord(BaseModel):
    """One working day of one employee."""

    employee_id: int
    date: date
    check_in: str = HourMinute
    check_out: str = HourMinute
    hours_worked: float = Field(ge=0, le=24)


class AnomalyRequest(BaseModel):
    """Days to check."""

    records: list[AttendanceRecord] = Field(max_length=50_000)


class AnomalyResult(BaseModel):
    """Verdict about one day."""

    is_anomaly: bool
    score: float = Field(description="Lower means more unusual")


class AnomalyResponse(BaseModel):
    """Verdicts in the order of the request."""

    results: list[AnomalyResult]
    total_anomalies: int


class LeaveHistory(BaseModel):
    """Leave days of the last months, the oldest first."""

    monthly_leave_days: list[float] = Field(max_length=120)


class LeavePrediction(BaseModel):
    """Forecast for the next month."""

    predicted_days: float = Field(ge=0)
    confidence: float = Field(ge=0, le=1, description="Rule of thumb, not a probability")


class Question(BaseModel):
    """Question of a user."""

    question: str = Field(min_length=1, max_length=1000)
    # The backend knows the time zone of the company.
    today: date | None = None


Metric = Literal[
    "headcount", "leavers", "attendance_rate", "late_days", "absent_days", "leave_days", "pending_leaves"
]


class Interpretation(BaseModel):
    """What the backend has to count to answer a question. No SQL and no numbers."""

    metric: Metric | None = Field(description="Nothing if the question is about something else")
    by_department: bool = False
    date_from: date | None = None
    date_to: date | None = None
    method: Literal["rules", "openai"] = "rules"


class PolicyAnswer(BaseModel):
    """Answer from the policy documents."""

    answer: str
    sources: list[str]
    method: Literal["search", "openai"] = "search"
