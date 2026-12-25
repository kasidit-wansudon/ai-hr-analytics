"""HTTP API of the ML service. The Laravel backend is its only client."""

import secrets
from datetime import date
from functools import lru_cache
from pathlib import Path
from typing import Annotated, Any

from fastapi import Depends, FastAPI, Header, HTTPException

from app import anomaly, leave, questions
from app.config import settings
from app.policy import PolicySearch
from app.schemas import (
    AnomalyRequest,
    AnomalyResponse,
    Interpretation,
    LeaveHistory,
    LeavePrediction,
    PolicyAnswer,
    Question,
    TurnoverBatchRequest,
    TurnoverBatchResponse,
)
from app.turnover import TurnoverModel


def check_key(x_api_key: Annotated[str, Header()] = "") -> None:
    """Refuse requests without the key, if one is configured."""
    expected = settings.ML_SERVICE_API_KEY
    if expected and not secrets.compare_digest(x_api_key.encode(), expected.encode()):
        raise HTTPException(401, "X-API-Key is missing or wrong")


app = FastAPI(title="HR analytics: ML service", version="1.1.0")
turnover = TurnoverModel()
policies = PolicySearch(Path(__file__).parent / "policies")
Protected = [Depends(check_key)]


@lru_cache
def openai_client() -> Any | None:
    """The client, or None when the key or the model is not set."""
    if not (settings.OPENAI_API_KEY and settings.OPENAI_MODEL):
        return None
    from openai import OpenAI

    # Both attempts together have to end before the backend stops waiting (25 seconds),
    # or the answer by rules comes too late.
    return OpenAI(api_key=settings.OPENAI_API_KEY, timeout=9, max_retries=1)


@app.get("/health")
def health() -> dict[str, Any]:
    """Tell whether the service runs and whether it uses a language model."""
    return {"status": "ok", "language_model": openai_client() is not None}


@app.post("/predict/turnover", dependencies=Protected)
def predict_turnover(request: TurnoverBatchRequest) -> TurnoverBatchResponse:
    """Score employees; the answer has the order of the request."""
    return TurnoverBatchResponse(predictions=[turnover.predict(e) for e in request.employees])


@app.post("/predict/leave", dependencies=Protected)
def predict_leave(history: LeaveHistory) -> LeavePrediction:
    """Forecast the leave days of the next month."""
    return leave.forecast(history.monthly_leave_days)


@app.post("/analyze/anomalies", dependencies=Protected)
def analyze_anomalies(request: AnomalyRequest) -> AnomalyResponse:
    """Mark unusual working days; the answer has the order of the request."""
    results = anomaly.detect(request.records)
    return AnomalyResponse(results=results, total_anomalies=sum(r.is_anomaly for r in results))


@app.post("/chat/interpret", dependencies=Protected)
def interpret(question: Question) -> Interpretation:
    """Find out what a question about HR data asks for."""
    today, client = question.today or date.today(), openai_client()
    if client is not None:
        found = questions.by_openai(client, settings.OPENAI_MODEL, question.question, today)
        if found is not None:
            return found
    return questions.by_rules(question.question, today)


@app.post("/chat/policy", dependencies=Protected)
def policy(question: Question) -> PolicyAnswer:
    """Answer a question from the policy documents."""
    return policies.answer(question.question, openai_client(), settings.OPENAI_MODEL)
