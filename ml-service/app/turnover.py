"""Turnover risk with hand-set weights.

This is a scorecard in the form of a logistic regression, not a trained model:
nobody measured the weights below, they are plausible guesses. `train` replaces
them by weights learned from real, labelled data.
"""

from typing import Any

import numpy as np
from sklearn.linear_model import LogisticRegression

from app.schemas import EmployeeFeatures, TurnoverPrediction

DEPARTMENTS = ["engineering", "sales", "hr", "marketing", "finance", "operations"]
ALIASES = {"human resources": "hr"}

FEATURES = [
    "tenure_months",
    "salary",
    "absence_rate",
    "performance_score",
    "recent_leave_days",
    *(f"dept_{d}" for d in DEPARTMENTS),
]

INTERCEPT = 0.5
WEIGHTS = np.array([-0.02, -0.8, 2.5, -0.6, 0.15, -0.1, 0.3, -0.05, 0.2, -0.15, 0.1])

# A typical employee. The factors of a prediction are measured from here, and
# a missing salary or performance score counts as typical.
TYPICAL = np.array([24, 0.25, 0.04, 3.0, 2, 0, 0, 0, 0, 0, 0], dtype=float)


class TurnoverModel:
    """Scores employees between 0 and 1."""

    def __init__(self) -> None:
        self.weights = WEIGHTS.copy()
        self.intercept = INTERCEPT
        self.trained = False

    def train(self, employees: list[EmployeeFeatures], left: list[bool]) -> dict[str, Any]:
        """Learn the weights from employees of whom it is known whether they left."""
        if len(employees) != len(left):
            raise ValueError("every employee needs a label")
        if len(set(left)) < 2:
            raise ValueError("the data needs employees who left and employees who stayed")
        x = np.array([self._vector(e) for e in employees])
        model = LogisticRegression(max_iter=5000).fit(x, np.array(left))
        self.weights = model.coef_[0]
        self.intercept = float(model.intercept_[0])
        self.trained = True
        return {"samples": len(left), "accuracy_on_training_data": float(model.score(x, left))}

    def predict(self, employee: EmployeeFeatures) -> TurnoverPrediction:
        """Return the score and the factors that move it most."""
        vector = self._vector(employee)
        score = 1 / (1 + np.exp(-(self.intercept + float(self.weights @ vector))))
        effects = self.weights * (vector - TYPICAL)
        order = np.argsort(-np.abs(effects))
        factors = {FEATURES[i]: round(float(effects[i]), 3) for i in order if abs(effects[i]) >= 0.05}
        return TurnoverPrediction(
            risk_score=round(float(score), 4),
            risk_level="low" if score < 0.3 else "medium" if score < 0.7 else "high",
            factors=dict(list(factors.items())[:5]),
        )

    @staticmethod
    def _vector(e: EmployeeFeatures) -> np.ndarray:
        department = e.department.strip().lower()
        department = ALIASES.get(department, department)
        salary = TYPICAL[1] if e.salary is None else min(max((e.salary - 20_000) / 180_000, 0.0), 1.0)
        performance = TYPICAL[3] if e.performance_score is None else e.performance_score
        return np.array([
            e.tenure_months, salary, e.absence_rate, performance, e.recent_leave_days,
            *(float(department == d) for d in DEPARTMENTS),
        ])
