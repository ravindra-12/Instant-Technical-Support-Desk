# Instant Technical Support Desk - Backend API

A production-ready Laravel REST API for managing technical support tickets with multi-role access, Razorpay payment integration, and real-time Pusher chat.

## Features

✅ **Multi-Role System**: Client, Engineer, Delivery Manager, Admin  
✅ **Ticket Management**: Complete lifecycle from creation to closure  
✅ **Payment Integration**: Razorpay for review fee and final amount payments  
✅ **Real-time Chat**: Pusher integration for live messaging  
✅ **Engineer Reviews**: Structured review submission with root cause and fix plan  
✅ **Proposal System**: Delivery manager sends proposals with final amounts  
✅ **Task Management**: Tasks created after payment with status tracking  
✅ **Activity Logging**: Complete audit trail with SLA breach tracking  
✅ **JWT Authentication**: Secure token-based API authentication  
✅ **Role-Based Authorization**: Granular permission checks on all endpoints  

## Installation

### Prerequisites
- PHP 8.2+
- Laravel 11+
- MySQL 8.0+
- Composer
- Node.js (for Vite)

### Setup Steps

1. **Clone and Install Dependencies**
```bash
cd InstantTechnicalSupportDesk
composer install
npm install
```

2. **Environment Setup**
```bash
cp .env.example .env
php artisan key:generate
php artisan jwt:secret
```

3. **Configure Environment**
Edit `.env` and set:
- Database credentials
- Razorpay keys
- Pusher credentials (optional, can be disabled)
- JWT secret

4. **Database Setup**
```bash
php artisan migrate
php artisan db:seed --class=DatabaseSeeder
```

5. **Run Server**
```bash
php artisan serve
```

API will be available at: `http://localhost:8000/api`

## Database Schema

### Users Table
- `id`, `role` (ENUM), `name`, `email`, `phone`, `company_name`, `password`, `status`

### Tickets Table
- `id`, `ticket_code`, `client_id`, `assigned_engineer_id`, `delivery_manager_id`
- `issue_type`, `technology_stack`, `urgency`, `deadline`
- `description`, `status` (ENUM), `review_fee_paid`, `final_amount`

### Payments Table
- `id`, `ticket_id`, `payment_type` (REVIEW/FINAL), `amount`
- `razorpay_order_id`, `razorpay_payment_id`, `razorpay_signature`, `status`

### Chats Table
- `id`, `ticket_id`, `is_active`

### ChatMessages Table
- `id`, `chat_id`, `sender_id`, `message_type` (TEXT/FILE/SYSTEM), `message`, `file_url`

### Tasks Table
- `id`, `ticket_id`, `assigned_to`, `title`, `description`, `status`

### EngineerReviews Table
- `id`, `ticket_id`, `engineer_id`, `root_cause`, `fix_plan`, `estimated_hours`

### ActivityLogs Table
- `id`, `ticket_id`, `user_id`, `action`, `details`, `sla_breach_at`

## API Endpoints

### Authentication

**Register**
```
POST /api/auth/register
{
  "role": "CLIENT|ENGINEER|DELIVERY_MANAGER",
  "name": "John Doe",
  "email": "john@example.com",
  "phone": "9999999999",
  "company_name": "Acme Corp",
  "password": "password123",
  "password_confirmation": "password123"
}
```

**Login**
```
POST /api/auth/login
{
  "email": "john@example.com",
  "password": "password123"
}
```

Response:
```json
{
  "message": "Login successful",
  "user": { /* user data */ },
  "token": "eyJ0eXAiOiJKV1QiLCJhbGc..."
}
```

**Get Current User**
```
GET /api/auth/me
Authorization: Bearer {token}
```

**Refresh Token**
```
POST /api/auth/refresh
Authorization: Bearer {token}
```

**Logout**
```
POST /api/auth/logout
Authorization: Bearer {token}
```

### Tickets

**Create Ticket (CLIENT only)**
```
POST /api/tickets
Authorization: Bearer {token}
{
  "issue_type": "Bug Fix",
  "technology_stack": "Laravel, React",
  "urgency": "HIGH",
  "deadline": "2025-01-15",
  "description": "Application crashes when submitting form..."
}
```

**List Tickets**
```
GET /api/tickets
Authorization: Bearer {token}
```
- Clients see their tickets
- Engineers see assigned tickets
- Delivery managers see managed tickets
- Admins see all tickets

**Get Ticket Details**
```
GET /api/tickets/{ticket_id}
GET /api/tickets/code/{ticket_code}
Authorization: Bearer {token}
```

### Payments

**Create Razorpay Order**
```
POST /api/payments/create-order
Authorization: Bearer {token}
{
  "ticket_id": 1,
  "payment_type": "REVIEW|FINAL"
}
```

Response includes `razorpay_order_id` for frontend payment processing.

**Get Payment Status**
```
GET /api/payments/ticket/{ticket_id}
Authorization: Bearer {token}
```

### Engineer Endpoints

**Get My Tickets**
```
GET /api/engineer/tickets
Authorization: Bearer {engineer_token}
```

**Get Pending Reviews**
```
GET /api/engineer/reviews/pending
Authorization: Bearer {engineer_token}
```

**Submit Review**
```
POST /api/engineer/reviews/submit
Authorization: Bearer {engineer_token}
{
  "ticket_id": 1,
  "root_cause": "Missing null check in validation logic...",
  "fix_plan": "Add proper null validation and error handling...",
  "estimated_hours": 4
}
```

**Get My Tasks**
```
GET /api/engineer/tasks
Authorization: Bearer {engineer_token}
```

**Get Pending Tasks**
```
GET /api/engineer/tasks/pending
Authorization: Bearer {engineer_token}
```

**Update Task Status**
```
POST /api/engineer/tasks/update-status
Authorization: Bearer {engineer_token}
{
  "task_id": 1,
  "status": "PENDING|IN_PROGRESS|COMPLETED"
}
```

### Delivery Manager Endpoints

**Get My Tickets**
```
GET /api/delivery-manager/tickets
Authorization: Bearer {dm_token}
```

**Get Pending Proposals**
```
GET /api/delivery-manager/proposals/pending
Authorization: Bearer {dm_token}
```

**Send Proposal**
```
POST /api/delivery-manager/proposals/send
Authorization: Bearer {dm_token}
{
  "ticket_id": 1,
  "final_amount": 15000
}
```

### Chat & Messaging

**Get Chat by ID**
```
GET /api/chats/{chat_id}
Authorization: Bearer {token}
```

**Get Chat by Ticket**
```
GET /api/chats/ticket/{ticket_id}
Authorization: Bearer {token}
```

**Send Message**
```
POST /api/chats/messages
Authorization: Bearer {token}
{
  "chat_id": 1,
  "message_type": "TEXT|FILE",
  "message": "Here's the solution...",
  "file": null  // optional file upload
}
```

**List Messages**
```
GET /api/chats/{chat_id}/messages
Authorization: Bearer {token}
```

### Webhooks

**Razorpay Payment Webhook**
```
POST /api/webhooks/razorpay/payment
```
Handles payment completion, verification, and status updates.
- Review payment: Assigns engineer/DM, creates chat, updates status
- Final payment: Creates tasks, updates status to IN_PROGRESS

## Ticket Status Flow

```
PAYMENT_PENDING
  ↓ (Review payment completed)
REVIEW_PENDING
  ↓ (Engineer submits review)
UNDER_REVIEW
  ↓ (Delivery manager sends proposal)
PROPOSAL_SENT
  ↓ (Client pays final amount)
AWAITING_FINAL_PAYMENT
  ↓ (Final payment completed)
IN_PROGRESS
  ↓ (All tasks completed)
QA_IN_PROGRESS
  ↓ (Resolution approved)
RESOLVED
  ↓ (Client closes ticket)
CLOSED
```

## SLA Monitoring

Activity logs track SLA breaches:
- **Review SLA**: 20 minutes from ticket creation
- **Proposal SLA**: 30 minutes from review submission
- **Chat Reply SLA**: 15 minutes

Check `activity_logs` table for `sla_breach_at` timestamp.

## Role-Based Access Control

### CLIENT
- Create tickets
- View own tickets
- Send chat messages
- Pay for reviews and final amounts
- View proposals

### ENGINEER
- View assigned tickets
- Submit technical reviews
- View tasks
- Update task status
- View chat (read-only)

### DELIVERY_MANAGER
- View assigned tickets
- Send proposals with final amounts
- Send/receive chat messages
- Track status

### ADMIN
- View all tickets
- View all users
- View all chats
- Access activity logs
- Manual status updates

## Authentication

All API endpoints (except login/register and webhooks) require JWT token in Authorization header:

```
Authorization: Bearer {your_jwt_token}
```

Tokens include user role in custom claims for role-based middleware validation.

## Error Handling

Standard HTTP status codes:
- `200`: Success
- `201`: Created
- `400`: Bad Request / Validation Failed
- `401`: Unauthorized / Invalid Token
- `403`: Forbidden / Insufficient Permissions
- `404`: Not Found
- `500`: Server Error

Error Response Format:
```json
{
  "message": "Error description",
  "error": "Detailed error info"
}
```

## Configuration

### Razorpay Integration
- Set `RAZORPAY_KEY_ID` and `RAZORPAY_KEY_SECRET` in .env
- Webhook endpoint: `POST /api/webhooks/razorpay/payment`

### Pusher Real-time Chat
- Optional integration - set `PUSHER_ENABLED=true` in .env
- Requires Pusher account and credentials
- Falls back gracefully if disabled

### Middleware

**Authentication**
```php
Route::middleware('auth:api')->group(function () { ... });
```

**Role-Based**
```php
Route::middleware('role:CLIENT,ENGINEER')->group(function () { ... });
```

## Testing

Run tests with:
```bash
php artisan test
```

## File Storage

Chat file uploads stored in `storage/app/public/chat_files/`

Serve with:
```bash
php artisan storage:link
```

## Logging

All major actions logged to activity_logs:
- Ticket status changes
- Payment completions
- Review submissions
- Proposal sends
- Task updates

Check `storage/logs/laravel.log` for debug information.

## Security Best Practices

✓ JWT tokens with expiration  
✓ Role-based authorization on all endpoints  
✓ Input validation on all requests  
✓ Razorpay signature verification  
✓ File upload restrictions (5MB max)  
✓ SQL injection prevention (Eloquent ORM)  
✓ CORS configuration  

## License

Proprietary - All rights reserved

## Support

For issues or questions, contact the development team.
