"""The contract with the Laravel backend."""

from app import main

EMPLOYEE = {"tenure_months": 3, "salary": 30000, "absence_rate": 0.5, "department": "Sales", "recent_leave_days": 9}
DAY = {"employee_id": 1, "date": "2026-01-05", "check_in": "09:00", "check_out": "17:30", "hours_worked": 8.5}


def test_answers_keep_the_order(client):
    calm = {**EMPLOYEE, "tenure_months": 100, "absence_rate": 0, "recent_leave_days": 0}
    answer = client.post("/predict/turnover", json={"employees": [EMPLOYEE, calm]}).json()["predictions"]
    assert answer[0]["risk_score"] > answer[1]["risk_score"]
    night = {**DAY, "check_in": "02:00", "check_out": "23:00", "hours_worked": 21}
    answer = client.post("/analyze/anomalies", json={"records": [DAY, night]}).json()
    assert [r["is_anomaly"] for r in answer["results"]] == [False, True] and answer["total_anomalies"] == 1


def test_other_endpoints(client):
    assert client.get("/health").json() == {"status": "ok", "language_model": False}
    assert client.post("/predict/leave", json={"monthly_leave_days": [2, 2]}).json()["predicted_days"] == 2
    found = client.post("/chat/interpret", json={"question": "headcount by department"}).json()
    assert (found["metric"], found["by_department"], found["method"]) == ("headcount", True, "rules")
    found = client.post("/chat/interpret", json={"question": "late today", "today": "2026-02-03"}).json()
    assert found["date_from"] == found["date_to"] == "2026-02-03"
    assert client.post("/chat/policy", json={"question": "sick leave"}).json()["sources"]


def test_a_language_model_that_hangs_leaves_time_for_the_rules(monkeypatch):
    monkeypatch.setattr(main.settings, "OPENAI_API_KEY", "invented")
    monkeypatch.setattr(main.settings, "OPENAI_MODEL", "some-model")
    model = main.openai_client()
    assert model.timeout * (model.max_retries + 1) <= 20  # the backend waits 25 seconds


def test_bad_input_is_refused(client):
    for path, body in [
        ("/analyze/anomalies", {"records": [{**DAY, "check_in": "9 am"}]}),
        ("/analyze/anomalies", {"records": [{**DAY, "check_in": "25:00"}]}),
        ("/predict/turnover", {"employees": [{**EMPLOYEE, "absence_rate": 2}]}),
        ("/chat/policy", {"question": ""}),
    ]:
        assert client.post(path, json=body).status_code == 422, (path, body)


def test_key(client, monkeypatch):
    monkeypatch.setattr(main.settings, "ML_SERVICE_API_KEY", "right")
    body = {"monthly_leave_days": [1]}
    assert client.post("/predict/leave", json=body).status_code == 401
    assert client.post("/predict/leave", json=body, headers={"X-API-Key": "wrong"}).status_code == 401
    assert client.post("/predict/leave", json=body, headers={"X-API-Key": "right"}).status_code == 200
    assert client.get("/health").status_code == 200
