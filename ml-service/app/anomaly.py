"""Unusual working days, found with an isolation forest."""

from datetime import date

import numpy as np
from sklearn.ensemble import IsolationForest

from app.schemas import AnomalyResult, AttendanceRecord

# With fewer days there is nothing to learn from, and the forest is trained on
# invented normal days (9:00 to 17:30) instead.
MIN_RECORDS = 100
# Share of the days that get a flag. The forest only ranks how unusual a day
# is; where to draw the line is a decision.
FLAGGED = 0.03


def detect(records: list[AttendanceRecord]) -> list[AnomalyResult]:
    """Return a verdict for every record, in the same order."""
    if not records:
        return []
    x = np.array([_features(r.date, r.check_in, r.check_out, r.hours_worked) for r in records])
    # Equal days must get equal verdicts, whatever the order of the request.
    training = x[np.lexsort(x.T)] if len(records) >= MIN_RECORDS else _normal_days()
    forest = IsolationForest(n_estimators=100, contamination=FLAGGED, random_state=42).fit(training)
    scores = forest.decision_function(x)
    return [AnomalyResult(is_anomaly=bool(s < 0), score=round(float(s), 4)) for s in scores]


def _features(day: date, check_in: str, check_out: str, hours: float) -> list[float]:
    return [_hour(check_in), _hour(check_out), hours, float(day.weekday() >= 5)]


def _hour(value: str) -> float:
    hours, minutes = value.split(":")
    return int(hours) + int(minutes) / 60


def _normal_days() -> np.ndarray:
    rng = np.random.default_rng(42)
    check_in = rng.normal(9.0, 0.5, 300)
    check_out = rng.normal(17.5, 0.5, 300)
    return np.column_stack([check_in, check_out, check_out - check_in, np.zeros(300)])
