# KarmoBD

KarmoBD is a teen jobs platform for Bangladesh, connecting teenagers with safe, age-appropriate part-time work opportunities such as home tutoring, wall art, photography, and local errands.

Built as a CSE299 project at North South University.

## Features

- Teen and employer registration and login
- Job posting and browsing
- Job applications and application tracking
- Employer dashboard for managing postings and applicants
- In-app messaging between teens and employers
- Reviews and profiles
- Admin dashboard

## Tech stack

- **Frontend:** HTML, CSS, vanilla JavaScript (`frontend/`)
- **Backend:** PHP with MySQLi (`backend/`)
- **Database:** MySQL

## Running locally

1. Install XAMPP (or any Apache + PHP + MySQL stack).
2. Copy this project into your web root (e.g. `htdocs/karmobd`).
3. Start Apache and MySQL.
4. The backend connects to MySQL on `localhost` as `root` with no password by default (`backend/db.php`) and creates the `karmobd` database automatically.
5. Open `frontend/index.html` through your local server.
