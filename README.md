# HR Analytics

[![CI](https://github.com/kasidit-wansudon/ai-hr-analytics/actions/workflows/ci.yml/badge.svg)](https://github.com/kasidit-wansudon/ai-hr-analytics/actions)

A web application for an HR department: employees, attendance, leave with
approval, PDF reports, a rough turnover score, detection of unusual working
days, and questions in plain English. Three parts: a Laravel API, a Vue page
and a Python service for the analysis.

![Dashboard with attendance by day, employees by department and turnover risk](docs/dashboard.png)

**State:** a portfolio project from March 2026, made to work in December 2026.
It runs with an invented company and was never used with real employees.

## Run it

Needs PHP 8.3 or newer with SQLite and GD, Composer, Node 22.12 or newer and
Python 3.11 or newer. Each part needs its own terminal.

```bash
# 1. API on port 8000
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed      # answer "yes" to create the SQLite file
php artisan serve

# 2. Analysis on port 8001
cd ml-service
python3 -m venv .venv
.venv/bin/pip install -r requirements.txt
.venv/bin/uvicorn app.main:app --port 8001

# 3. Page on http://localhost:3000
cd frontend
npm install
npm run dev
```

The demo accounts all have the password `password`:
`admin@example.com` (sees the company), `alice.johnson@example.com` (manager,
sees engineering), `bob.smith@example.com` (employee, sees himself). As admin,
press "Find unusual days" on the attendance page once to fill in the flags.

**Docker:** copy `.env.example` to `.env`, fill in `APP_KEY` and `DB_PASSWORD`,
run `docker compose up --build`, then
`docker compose exec backend php artisan db:seed`. This uses MySQL. The files
were checked with `docker compose config`, but I have not built the images yet.

## What it does

| | |
|---|---|
| Roles | An admin sees the company, a manager the own department without salaries, an employee the own record. Nobody decides about the own leave. |
| Companies | Several companies can share one installation. Every query is limited to the company of the user. |
| Attendance | Check-in and check-out, late after 9:15 (`HR_LATE_AFTER`), shifts over midnight. |
| Leave | Counts working days from Monday to Friday, refuses overlapping requests. Public holidays are not known. |
| Reports | PDF for a period. The scheduler writes one for the last month on the first day of each month. |
| Accounts | Made by an admin with `POST /api/users`; there is no page for it and no open registration. |

### The analysis, honestly

- **Turnover risk** is a scorecard: tenure, salary, absences, leave days and
  department with weights that I chose. It is not learned from data, because
  there is no data to learn from. `TurnoverModel.train` can learn weights from
  real, labelled records. Do not decide about people with this number.
- **Unusual days** come from an isolation forest that is trained on the days
  it looks at. It marks the most unusual 3 percent, also in a company where
  nothing is wrong.
- **Leave forecast** is an average of twelve months in which recent months
  count more.
- **Questions about data** are translated into one of seven metrics and a
  period. Laravel then counts, with the permissions of the user. Questions
  about anything else get no answer.
- **Questions about policies** are answered with the best matching section of
  three invented policy documents in `ml-service/app/policies`.

With `OPENAI_API_KEY` and `OPENAI_MODEL` set for the Python service, a language
model does the translation and writes the policy answers. It gets the question
and the policy sections, never records of employees. This path is tested with a
stand-in for the OpenAI client, not with the real service.

## Tests

```bash
cd backend    && composer test                  # style and API, on SQLite in memory
cd ml-service && .venv/bin/python -m pytest
cd frontend   && npm test && npm run build
```

The backend tests also run on MySQL when `DB_CONNECTION=mysql` and the other
`DB_` variables are set; CI does that.

## Code

```
backend/app/Models/BelongsToTenant.php    keeps companies apart
backend/app/Providers/AppServiceProvider  who may do what
backend/app/Services/Metrics.php          all numbers for dashboard, reports and questions
backend/routes/api.php                    the API
ml-service/app                            turnover, anomaly, leave, questions, policy
frontend/src/views                        one file for each page
```

## Before real use

Missing are at least: password reset and change, a log of who changed what,
rules for deleting old records, public holidays, and a web server in front of
PHP instead of `artisan serve`.

## License

MIT, see [LICENSE](LICENSE).
