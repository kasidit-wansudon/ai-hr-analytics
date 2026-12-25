# HR Analytics

[![CI](https://github.com/kasidit-wansudon/ai-hr-analytics/actions/workflows/ci.yml/badge.svg)](https://github.com/kasidit-wansudon/ai-hr-analytics/actions)

A web application for an HR department: employees, attendance, leave with
approval, accounts with roles, a log of important changes, PDF reports, a rough
turnover score, detection of unusual working days, and questions in plain
English. Three parts: a Laravel API, a Vue page and a Python service for the
analysis.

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

What happens at night (absences, unusual days, the monthly report) needs a
fourth terminal with `php artisan schedule:work` in `backend`.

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
| Attendance | Check-in and check-out, late after 09:15 (`HR_LATE_AFTER`), shifts over midnight. Every night the scheduler writes an absence for whoever was in the company on a working day without a check-in or approved leave. A day without any check-in is left out: the company was closed, or does not use the check-in. Leave that is approved later, and a holiday that is entered later, take the absence away again; removing the holiday brings it back. |
| Leave | Counts working days from Monday to Friday without the public holidays, refuses overlapping requests. Leave over the end of a month counts in each month with its days there. |
| Public holidays | Entered by an admin for the own company; there is no list in the code. Adding or removing one counts the open and approved requests of that day again. |
| Reports | PDF for a period, with Latin, Greek, Cyrillic and Thai letters (tone marks stand close to the vowel below them). Others, for example Chinese and Japanese, become empty boxes. The scheduler writes one for the last month on the first day of each month. |
| Accounts | Made by an admin, linked to an employee, switched off and on again. There is no open registration. See below. |
| Log | Who changed accounts, roles, salaries, leave decisions and holidays, and when. Only admins of the same company read it, and nobody can change it in the application. |

### A new company

There is no page for it, so no stranger can make one. Whoever runs the server
uses a command. It asks for what is not given:

```bash
php artisan company:create "Jane Doe" jane@example.com
docker compose exec backend php artisan company:create    # with Docker
```

It makes an empty company with Jane as its admin and prints a link with which
she chooses a password, once and within one hour. If the hour is over, or the
only admin has forgotten the password, `php artisan account:reset-link
jane@example.com` prints another one. The links begin with `PAGE_URL` from
`.env`: set it to the address where people open the page.

### Accounts

- An admin adds an account on the page "Accounts" and makes a **link** with
  which the person chooses a password. The link works once and for one hour.
  The database has only a hash of it, and nothing is sent by e-mail: the admin
  hands it over. The same link helps whoever has forgotten the password.
- An admin corrects the name and the address of an account on its page. The
  person signs in with the new address from then on, with the same password. A
  notice says so on the pages of a session that was open before, after the next
  reload. Nobody gets an e-mail, so the admin has to tell the person as well.
  The record of the employee has its own name and address.
- Everybody changes the own password with the current one. All other sessions
  of the account end then.
- Switching an account off ends its sessions at once. So does the status
  "resigned" or "terminated" of the employee.
- Nobody can switch off the own account, and a company always keeps one admin
  who can sign in.

### The analysis, honestly

- **Turnover risk** is a scorecard: tenure, salary, absences, leave days and
  department with weights that I chose. A manager gets it without the salary,
  because the salary could be calculated from the score. So the score that an
  admin sees can differ. It is not learned from data, because
  there is no data to learn from. `TurnoverModel.train` can learn weights from
  real, labelled records. Do not decide about people with this number.
- **Unusual days** come from an isolation forest that is trained on the days
  it looks at. It marks the most unusual 3 percent, also in a company where
  nothing is wrong.
- **Leave forecast** is an average of twelve months in which recent months
  count more.
- **Questions about data** are translated into one of seven metrics and a
  period: a date, a month, a quarter, a year, or words like "yesterday", "last
  week" and "last 3 months". Without a period that it understands it takes the
  last 30 days and says so. Laravel then counts, with the permissions of the
  user. Questions about anything else get no answer.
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
`DB_` variables are set; CI does that. The ones in `SameMomentTest` send several requests at the
same moment and run only there. They empty the database, so give them their own.

## Code

```
backend/app/Models/BelongsToTenant.php    keeps companies apart
backend/app/Providers/AppServiceProvider  who may do what
backend/app/Services/Admins.php           a company keeps an admin
backend/app/Console/Commands              new company, reset link, absences, unusual days, monthly report
backend/app/Services/WorkingDays.php      counts leave days
backend/app/Models/LogEntry.php           who changed what
backend/app/Services/Metrics.php          all numbers for dashboard, reports and questions
backend/routes/api.php                    the API
ml-service/app                            turnover, anomaly, leave, questions, policy
frontend/src/views                        one file for each page
```

## Before real use

Missing are at least: a page for departments and positions (a new company needs
them before its first employee, and only the API can add them: `POST
/api/departments` and `POST /api/departments/{id}/positions`), a second factor
for signing in, rules for deleting old records, the log included, and a web
server with HTTPS in front of PHP instead of `artisan serve`.

Check-ins are stored in local time. When the clock goes back, one hour comes
twice. A check-in in the second one is taken for the first, and that shift gets
one hour too much.

## License

MIT, see [LICENSE](LICENSE). The font Sarabun in `backend/resources/fonts` has the
SIL Open Font License.
