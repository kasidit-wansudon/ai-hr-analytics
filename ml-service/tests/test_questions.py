"""Questions about data and policies."""

from datetime import date
from pathlib import Path

import pytest

from app import questions
from app.policy import NOTHING_FOUND, PolicySearch

TODAY = date(2026, 5, 14)  # a Thursday


@pytest.mark.parametrize(("text", "metric", "by_department", "start", "end"), [
    ("Show me resignations in Q1 by department", "leavers", True, "2026-01-01", "2026-03-31"),
    ("How many employees do we have?", "headcount", False, None, None),
    ("How many people were late last month?", "late_days", False, "2026-04-01", "2026-04-30"),
    ("attendance rate per team this month", "attendance_rate", True, "2026-05-01", "2026-05-14"),
    ("Which department has the most absences in 2025?", "absent_days", True, "2025-01-01", "2025-12-31"),
    ("How many vacation days were taken last year?", "leave_days", False, "2025-01-01", "2025-12-31"),
    ("Are there open leave requests?", "pending_leaves", False, None, None),
    ("turnover in Q4", "leavers", False, "2025-10-01", "2025-12-31"),  # Q4 of this year is in the future
    ("turnover in Q4 2024", "leavers", False, "2024-10-01", "2024-12-31"),
    ("late arrivals last week", "late_days", False, "2026-05-04", "2026-05-10"),
    ("How many people were late yesterday?", "late_days", False, "2026-05-13", "2026-05-13"),
    ("absences last quarter", "absent_days", False, "2026-01-01", "2026-03-31"),
    ("absences this quarter", "absent_days", False, "2026-04-01", "2026-05-14"),
    ("How many absences in November?", "absent_days", False, "2025-11-01", "2025-11-30"),
    ("absences in March 2025", "absent_days", False, "2025-03-01", "2025-03-31"),
    ("late arrivals Feb 2024", "late_days", False, "2024-02-01", "2024-02-29"),
    ("late arrivals in May", "late_days", False, "2026-05-01", "2026-05-31"),
    ("late arrivals in June last year", "late_days", False, "2025-06-01", "2025-06-30"),
    ("late arrivals since March", "late_days", False, "2026-03-01", "2026-05-14"),
    ("May I see the late arrivals of last week?", "late_days", False, "2026-05-04", "2026-05-10"),
    ("late arrivals last 3 months", "late_days", False, "2026-02-15", "2026-05-14"),
    ("late arrivals in the past 10 days", "late_days", False, "2026-05-05", "2026-05-14"),
    ("late arrivals on 2026-04-01", "late_days", False, "2026-04-01", "2026-04-01"),
    ("late arrivals from 2026-04-01 to 2026-04-10", "late_days", False, "2026-04-01", "2026-04-10"),
    ("How many employees left in Q1?", "leavers", False, "2026-01-01", "2026-03-31"),
    # Not understood, and the backend says so.
    ("late arrivals from January to March 2026", "late_days", False, None, None),
    ("late arrivals before 2026-04-01", "late_days", False, None, None),
    ("late arrivals on 2026-02-30", "late_days", False, None, None),
    ("What is the weather?", None, False, None, None),
])
def test_rules(text, metric, by_department, start, end):
    found = questions.by_rules(text, TODAY)
    got = (found.metric, found.by_department, *(d and d.isoformat() for d in (found.date_from, found.date_to)))
    assert got == (metric, by_department, start, end)


def test_months_back_from_the_end_of_a_month():
    period = questions.by_rules("absences in the last 3 months", date(2026, 5, 31))
    assert (period.date_from, period.date_to) == (date(2026, 3, 1), date(2026, 5, 31))
    period = questions.by_rules("absences last quarter", date(2026, 2, 1))
    assert (period.date_from, period.date_to) == (date(2025, 10, 1), date(2025, 12, 31))


def test_december_belongs_to_its_year():
    assert questions._months(2025, 10, 3) == (date(2025, 10, 1), date(2025, 12, 31))


def test_language_model(fake_openai):
    client = fake_openai('{"metric": "leavers", "by_department": true, "date_from": "2026-01-01", "date_to": null}')
    found = questions.by_openai(client, "some-model", "who went away?", TODAY)
    assert (found.metric, found.by_department, found.method) == ("leavers", True, "openai")
    assert client.requests[0]["model"] == "some-model" and "2026-05-14" in client.requests[0]["messages"][0]["content"]


@pytest.mark.parametrize("answer", [
    "sorry", "[]", '{"metric": "salaries"}', '{"metric": "headcount", "date_from": "soon"}', RuntimeError("no network"),
])
def test_useless_answers_of_the_model_are_dropped(fake_openai, answer):
    assert questions.by_openai(fake_openai(answer), "m", "x", TODAY) is None


@pytest.fixture(scope="module")
def policies() -> PolicySearch:
    return PolicySearch(Path(questions.__file__).parent / "policies")


@pytest.mark.parametrize(("question", "source"), [
    ("How many sick days do I get per year?", "Leave Policy: Sick Leave"),
    ("How much vacation can I take?", "Leave Policy: Annual Leave"),
    ("Can I work from home?", "Attendance Policy: Remote Work"),
    ("What happens if I am late?", "Attendance Policy: Tardiness"),
    ("Do I get paid for overtime?", "Attendance Policy: Overtime"),
    ("May I accept a gift from a supplier?", "Code of Conduct: Conflict of Interest"),
    ("How long is maternity leave?", "Leave Policy: Parental Leave"),
])
def test_policy_search_finds_the_section(policies, question, source):
    result = policies.answer(question)
    assert result.sources == [source]
    assert result.method == "search"


def test_policy_search_admits_that_it_does_not_know(policies):
    assert policies.answer("Who won the football match?").answer == NOTHING_FOUND
    assert policies.answer("???").sources == []


def test_policy_answer_of_the_language_model(policies, fake_openai):
    client = fake_openai("You get 12 days.")
    result = policies.answer("How many sick days do I get?", client, "some-model")
    assert (result.answer, result.method) == ("You get 12 days.", "openai")
    assert "12 days of paid sick leave" in client.requests[0]["messages"][0]["content"]
    for broken in (RuntimeError("quota"), "", None):
        assert policies.answer("How many sick days do I get?", fake_openai(broken), "m").method == "search"
