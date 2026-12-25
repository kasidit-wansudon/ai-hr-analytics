"""Forecast of leave days: an average in which recent months count more."""

import numpy as np

from app.schemas import LeavePrediction


def forecast(months: list[float]) -> LeavePrediction:
    """Predict the next month; every month counts half as much as the one after it."""
    if not months:
        return LeavePrediction(predicted_days=0, confidence=0)
    values = np.clip(np.array(months, dtype=float), 0, None)
    weights = 0.5 ** np.arange(len(values) - 1, -1, -1)
    predicted = float(values @ weights / weights.sum())
    # More months and less variation give more confidence.
    amount = min(len(values) / 12, 1)
    mean = float(values.mean())
    steady = max(0.0, 1 - float(values.std()) / mean) if mean > 0 else 1.0
    return LeavePrediction(predicted_days=round(predicted, 1), confidence=round(amount * (0.4 + 0.5 * steady), 2))
