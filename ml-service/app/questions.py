"""Finds out what a question about HR data asks for.

The result names one of a few metrics and a period. The backend counts, with
the permissions of the user. The model never sees data and never writes SQL.
"""

import json
import logging
import re
from datetime import date, timedelta
from typing import Any

from pydantic import ValidationError

from app.schemas import Interpretation

logger = logging.getLogger(__name__)

# The first match wins, so special words come before general ones.
METRICS: list[tuple[str, str]] = [
    ("pending_leaves", r"\b(pending|open|waiting)\b.*\b(leaves?|requests?|vacations?)\b|\bawaiting approval\b"),
    ("leavers", r"\b(resign\w*|leavers?|turnover|terminat\w*|quit|left the company|(who|employees|people|staff) left)\b"),
    ("late_days", r"\b(late|tard\w*)\b"),
    ("absent_days", r"\b(absent|absences?|absenteeism|missing)\b"),
    ("attendance_rate", r"\battendance\b"),
    ("leave_days", r"\b(leaves?|vacations?|sick days?|holidays?|days off)\b"),
    ("headcount", r"\b(headcount|how many (people|employees|staff)|number of (people|employees|staff)|employees|team size)\b"),
]


def by_rules(question: str, today: date) -> Interpretation:
    """Interpret a question with fixed patterns."""
    text = question.lower()
    metric = next((name for name, pattern in METRICS if re.search(pattern, text)), None)
    start, end = _period(text, today)
    return Interpretation(
        metric=metric,
        by_department=bool(re.search(r"\b(by|per|each|every|which) (department|team)s?\b|\bdepartments\b", text)),
        date_from=start,
        date_to=end,
    )


MONTHS = ["jan", "feb", "mar", "apr", "may", "jun", "jul", "aug", "sep", "oct", "nov", "dec"]
# "may", "march" and short names are other words as well, so those need something next to them.
MONTH = re.compile(
    r"\b(january|february|april|june|july|august|september|october|november|december)\b"
    r"|\b(?:in|of|for|during|since|last|this|and|to) (jan|feb|mar|march|apr|may|jun|jul|aug|sept?|oct|nov|dec)\b"
    r"|\b(jan|feb|mar|march|apr|may|jun|jul|aug|sept?|oct|nov|dec)\.? 20\d\d\b"
)


def _period(text: str, today: date) -> tuple[date | None, date | None]:
    if re.search(r"\b(before|until|after)\b", text):
        return None, None  # better no period than the wrong side of a date
    start, end = _named_period(text, today)
    if start and start <= today and re.search(r"\bsince\b", text):
        end = today
    return start, end


def _named_period(text: str, today: date) -> tuple[date | None, date | None]:
    month_start = today.replace(day=1)
    if days := re.findall(r"\b(20\d\d-\d\d-\d\d)\b", text):
        try:
            found = sorted(date.fromisoformat(d) for d in days)
        except ValueError:  # for example 2026-02-30
            return None, None
        return found[0], found[-1]
    year = re.search(r"\b(20\d\d)\b", text)
    if quarter := re.search(r"\bq([1-4])\b", text):
        first = 3 * int(quarter[1]) - 2
        y = int(year[1]) if year else today.year
        if not year and date(y, first, 1) > today:
            y -= 1  # a quarter that has not begun means the one of last year
        return _months(y, first, 3)
    if months := {next(filter(None, m.groups()))[:3] for m in MONTH.finditer(text)}:
        if len(months) > 1:
            return None, None
        number = MONTHS.index(months.pop()) + 1
        if year:
            y = int(year[1])
        elif "last year" in text:
            y = today.year - 1
        else:  # a month that has not begun means the one of last year
            y = today.year - (number > today.month)
        return _months(y, number, 1)
    if last := re.search(r"\b(?:last|past) (\d{1,3}) (day|week|month)s?\b", text):
        count = max(1, int(last[1]))
        if last[2] == "month":  # until today, from the day after the same day of that month
            year_before, month_before = divmod(12 * today.year + today.month - 1 - count, 12)
            end = _months(year_before, month_before + 1, 1)[1]
            return end.replace(day=min(end.day, today.day)) + timedelta(days=1), today
        return today - timedelta(days=count * (7 if last[2] == "week" else 1) - 1), today
    if "last quarter" in text or "this quarter" in text:
        first = 3 * ((today.month - 1) // 3) + 1
        if "this" in text:
            return date(today.year, first, 1), today
        return _months(today.year, first - 3, 3) if first > 1 else _months(today.year - 1, 10, 3)
    if "last month" in text:
        end = month_start - timedelta(days=1)
        return end.replace(day=1), end
    if "this month" in text:
        return month_start, today
    if "last week" in text:
        monday = today - timedelta(days=today.weekday() + 7)
        return monday, monday + timedelta(days=6)
    if "this week" in text:
        return today - timedelta(days=today.weekday()), today
    if "today" in text:
        return today, today
    if "yesterday" in text:
        return today - timedelta(days=1), today - timedelta(days=1)
    if "last year" in text:
        return date(today.year - 1, 1, 1), date(today.year - 1, 12, 31)
    if year:
        return date(int(year[1]), 1, 1), date(int(year[1]), 12, 31)
    if "this year" in text:
        return date(today.year, 1, 1), today
    return None, None


def _months(year: int, first: int, count: int) -> tuple[date, date]:
    after = first + count
    end = date(year + (after - 1) // 12, (after - 1) % 12 + 1, 1) - timedelta(days=1)
    return date(year, first, 1), end


INSTRUCTIONS = """You translate a question about HR data into JSON. Answer only with the JSON object.
Keys: metric (one of headcount, leavers, attendance_rate, late_days, absent_days, leave_days, pending_leaves,
or null if the question asks for something else), by_department (true or false), date_from and date_to
(YYYY-MM-DD or null). Today is {today}."""


def by_openai(client: Any, model: str, question: str, today: date) -> Interpretation | None:
    """Interpret a question with a language model; None if that did not work."""
    try:
        answer = client.chat.completions.create(
            model=model,
            messages=[
                {"role": "system", "content": INSTRUCTIONS.format(today=today.isoformat())},
                {"role": "user", "content": question},
            ],
            response_format={"type": "json_object"},
        )
        found = json.loads(answer.choices[0].message.content or "")
        return Interpretation(**{**found, "method": "openai"})
    except (ValidationError, ValueError, TypeError) as e:
        logger.warning("The model returned no usable interpretation: %s", e)
    except Exception as e:  # noqa: BLE001 - network, key, quota: the rules still work
        logger.warning("OpenAI failed, using the rules: %s", type(e).__name__)
    return None
