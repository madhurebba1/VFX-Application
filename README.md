# RebbaStudio – VFX Marketplace

**Create Beyond Reality.**

RebbaStudio is a specialized VFX marketplace designed to connect freelancers, independent creative teams, VFX studios, and production companies through a unified platform.

The platform helps creative professionals showcase their work, discover opportunities, collaborate on projects, manage assignments, and communicate with clients.

## Key Features

- **User Authentication:** Registration, login, and account management.
- **Multiple Account Types:** Freelancer, Independent Team, VFX Studio, Production Company, and Admin.
- **Provider Discovery:** Explore VFX professionals, teams, studios, and their services.
- **Portfolio Management:** Showcase creative work and professional experience.
- **Project Marketplace:** Publish, browse, and manage VFX projects.
- **Proposal Management:** Submit, review, accept, and reject project proposals.
- **Assignment Management:** Track project assignments and deliverables.
- **Messaging and Notifications:** Support communication and marketplace updates.
- **Organization Management:** Manage teams, members, and invitations.
- **Admin Panel:** Manage marketplace users, projects, services, moderation, and administrative workflows using Filament.

## Technology Stack

### Frontend

- Vue 3
- TypeScript
- Tailwind CSS
- Vite
- Vue Router
- Pinia
- Axios

### Backend

- PHP 8.3
- Laravel 12
- Laravel Sanctum
- REST API
- Filament Admin Panel

### Database and Infrastructure

- MySQL 8
- Redis (optional, depending on configured services)
- Docker

## Project Structure

```text
RebbaStudio/
│
├── backend/              # Laravel backend and REST API
│   ├── app/
│   ├── database/
│   ├── routes/
│   ├── storage/
│   └── README.md
│
├── frontend/             # Vue 3 frontend application
│   ├── src/
│   ├── public/
│   └── README.md
│
├── docs/                 # Project and technical documentation
│   ├── api/
│   └── database/
│
├── README.md             # Main project documentation
└── .gitignore
```

## Prerequisites

Install the following before setting up the application:

- Git
- PHP 8.3 or later
- Composer
- Node.js and npm
- MySQL 8
- A compatible web browser

Docker is optional for local development.

## Local Installation and Setup

The application consists of two independent parts: the Laravel backend and Vue frontend.

### 1. Clone the Repository

```bash
git clone <repository-url>
cd <repository-folder>
```

### 2. Configure the Backend

Navigate to the backend directory:

```bash
cd backend
```

Install PHP dependencies:

```bash
composer install
```

Create the environment configuration:

```bash
copy .env.example .env
```

Configure the database and application settings in `backend/.env`.

Create the MySQL database:

```sql
CREATE DATABASE rebbastudio;
```

Generate the application key:

```bash
php artisan key:generate
```

Clear cached configuration:

```bash
php artisan config:clear
```

Run database migrations:

```bash
php artisan migrate
```

Start the Laravel development server:

```bash
php artisan serve
```

Backend URL: `http://127.0.0.1:8000`

For detailed backend instructions, see **[Backend Setup Guide](backend/README.md)**.

### 3. Configure the Frontend

Open a second terminal and navigate to the frontend directory:

```bash
cd frontend
```

Install dependencies:

```bash
npm install
```

Configure the frontend environment variables in the appropriate `.env` file. Set the API base URL to the local Laravel backend.

Example:

```env
VITE_API_BASE_URL=http://127.0.0.1:8000
```

Start the development server:

```bash
npm run dev
```

Frontend URL: `http://localhost:5173`

For detailed frontend instructions, see **[Frontend Setup Guide](frontend/README.md)**.

## Running the Application

Keep both development servers running:

| Application     | Local URL             |
| --------------- | --------------------- |
| Vue Frontend    | http://localhost:5173 |
| Laravel Backend | http://127.0.0.1:8000 |

Ensure that the frontend API configuration, Laravel CORS settings, and Sanctum stateful domain configuration use compatible local origins.

## Database Documentation

Database structure, entities, relationships, and schema design are documented here:

- [Database Design](docs/database/database-design.md)

## API Documentation

The backend exposes REST API endpoints under:

```text
/api/v1
```

Refer to [API Structure](docs/api/api-structure.md) for API organization and endpoint documentation.

## Testing and Production Build

### Backend

```bash
cd backend
php artisan test
```

### Frontend

```bash
cd frontend
npm run build
```

## Environment and Security

- Never commit `.env` files or real credentials.
- Keep API keys, database passwords, and mail credentials private.
- Use `.env.example` to document required environment variables with safe placeholder values.
- Do not use development settings such as `APP_DEBUG=true` in production.
- Configure production database, storage, mail, queue, and payment services before deployment.

## Deployment

Docker configuration is available in the backend. Deployment automation and environment-specific deployment instructions will be documented as the CI/CD pipeline is finalized.

## Contributing

1. Create a feature branch.
2. Make your changes.
3. Run the relevant tests and build checks.
4. Commit your changes with a descriptive commit message.
5. Submit a pull request for review.

## License

Add the applicable project license before distributing or publishing this application.

# RebbaStudio

Marketplace for visual effects talent, studios, and the productions that hire them.

| Path        | What it is                                                                    |
| ----------- | ----------------------------------------------------------------------------- |
| `frontend/` | Vue 3 application. Do not treat it as the API.                                |
| `backend/`  | Laravel API and Filament admin. Not initialized yet. See `backend/README.md`. |
| `docs/`     | Architecture, database design, API structure, and setup.                      |

The Vue app talks to the Laravel API. Signed-in users manage marketplace work at `/dashboard`. Public team pages are `/teams` and `/teams/{slug}`. Administration stays in Filament at `/admin`. Production still needs the environment values listed in `backend/README.md`. Dashboard routes and remaining external-service limits are listed in `docs/marketplace-dashboards.md`.
