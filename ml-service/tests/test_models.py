"""Rules of the turnover score, the anomaly detection and the leave forecast."""

import random
from datetime import date, timedelta

import pytest

from app import anomaly, leave
from app.schemas import AttendanceRecord, EmployeeFeatures
from app.turnover import TYPICAL, WEIGHTS, TurnoverModel


def employee(**changes) -> EmployeeFeatures:
    return EmployeeFeatures(**{
        "tenure_months": 24, "salary": 65_000, "absence_rate": 0.04, "recent_leave_days": 2, **changes,
    })


@pytest.mark.parametrize(("changes", "more_risk"), [
    ({"absence_rate": 0.4}, True),
    ({"recent_leave_days": 12}, True),
    ({"tenure_months": 90}, False),
    ({"salary": 180_000}, False),
    ({"performance_score": 5}, False),
    ({"department": "Sales"}, True),
])
def test_direction_of_every_feature(changes, more_risk):
    model = TurnoverModel()
    base, changed = model.predict(employee()), model.predict(employee(**changes))
    assert (changed.risk_score > base.risk_score) is more_risk
    assert all((v > 0) is more_risk for v in changed.factors.values()), changed.factors


def test_typical_employee_is_low_risk_without_factors():
    result = TurnoverModel().predict(employee())
    assert (result.risk_level, result.factors) == ("low", {})
    assert len(TYPICAL) == len(WEIGHTS)


def test_missing_performance_is_neutral_and_not_a_factor():
    model = TurnoverModel()
    assert model.predict(employee()) == model.predict(employee(performance_score=3))


def test_missing_salary_is_neutral_and_not_a_factor():
    result = TurnoverModel().predict(employee(salary=None, absence_rate=0.4))
    assert result == TurnoverModel().predict(employee(salary=65_000, absence_rate=0.4))
    assert "salary" not in result.factors and "absence_rate" in result.factors


def test_factors_are_sorted_and_limited():
    result = TurnoverModel().predict(employee(
        tenure_months=1, salary=25_000, absence_rate=0.6, performance_score=1, department="sales", recent_leave_days=20,
    ))
    sizes = [abs(v) for v in result.factors.values()]
    assert result.risk_level == "high" and len(sizes) == 5 and sizes == sorted(sizes, reverse=True)


def test_department_names_of_the_backend_are_known():
    model = TurnoverModel()
    assert model.predict(employee(department="Human Resources")) == model.predict(employee(department="hr"))


def test_training_learns_from_labels():
    model = TurnoverModel()
    people = [employee(tenure_months=m) for m in range(0, 80, 4)]
    model.train(people, [p.tenure_months > 40 for p in people])  # the opposite of the hand-set weight
    assert model.predict(employee(tenure_months=70)).risk_score > model.predict(employee(tenure_months=5)).risk_score
    with pytest.raises(ValueError, match="who left"):
        model.train(people, [False] * len(people))


def workday(number: int, check_in="09:00", check_out="17:30", hours=8.5) -> AttendanceRecord:
    day = date(2026, 1, 5) + timedelta(weeks=number // 5, days=number % 5)
    return AttendanceRecord(employee_id=1, date=day, check_in=check_in, check_out=check_out, hours_worked=hours)


def ordinary_days(count: int) -> list[AttendanceRecord]:
    rng = random.Random(1)
    return [
        workday(i, f"08:{rng.randint(30, 59)}", f"17:{rng.randint(10, 40)}", round(rng.uniform(8.3, 9.1), 2))
        for i in range(count)
    ]


@pytest.mark.parametrize("ordinary", [3, 200])
def test_extreme_days_are_flagged(ordinary):
    days = ordinary_days(ordinary) + [workday(1, "03:00", "23:00", 20), workday(2, "14:00", "15:00", 1)]
    results = anomaly.detect(days)
    assert results[-1].is_anomaly and results[-2].is_anomaly
    assert sum(r.is_anomaly for r in results) <= max(2, 0.05 * len(days))


def test_learns_what_is_normal_here():
    night_shift = [workday(i, f"22:{i % 60:02}", "06:30", 8) for i in range(150)]
    assert anomaly.detect([workday(0, "22:30", "06:30", 8)])[0].is_anomaly
    assert not anomaly.detect(night_shift)[30].is_anomaly


def test_order_of_the_request_does_not_matter():
    days = ordinary_days(150)
    assert anomaly.detect(days[::-1]) == anomaly.detect(days)[::-1]
    assert anomaly.detect([]) == []


def test_leave_forecast():
    assert leave.forecast([]).predicted_days == 0
    assert leave.forecast([3]).predicted_days == 3
    assert leave.forecast([0, 0, 8]).predicted_days > leave.forecast([8, 0, 0]).predicted_days
    steady, wild = leave.forecast([5] * 12), leave.forecast([0, 10] * 6)
    assert steady.predicted_days == 5 and steady.confidence > wild.confidence
    assert leave.forecast([5] * 3).confidence < steady.confidence
