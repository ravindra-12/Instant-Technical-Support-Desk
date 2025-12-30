# API Quick Reference

## Base URL
```
http://localhost:8000/api
```

## Authentication Headers
```
Authorization: Bearer {jwt_token}
Content-Type: application/json
```

---

## 🔐 Authentication Endpoints

### Register
```
POST /auth/register
Body: {
  "role": "CLIENT|ENGINEER|DELIVERY_MANAGER",
  "name": "Name",
  "email": "email@example.com",
  "phone": "9999999999",
  "company_name": "Company (optional)",
  "password": "password123",
  "password_confirmation": "password123"
}
Response: { user, token }
```

### Login
```
POST /auth/login
Body: {
  "email": "email@example.com",
  "password": "password123"
}
Response: { user, token }
Auth Required: ✗
```

### Get Current User
```
GET /auth/me
Auth Required: ✓
Response: { user }
```

### Refresh Token
```
POST /auth/refresh
Auth Required: ✓
Response: { token }
```

### Logout
```
POST /auth/logout
Auth Required: ✓
Response: { message }
```

---

## 🎫 Ticket Endpoints

### Create Ticket (CLIENT only)
```
POST /tickets
Auth Required: ✓
Body: {
  "issue_type": "Bug Fix",
  "technology_stack": "Laravel, React",
  "urgency": "LOW|MEDIUM|HIGH|CRITICAL",
  "deadline": "2025-01-15 (optional)",
  "description": "Description..."
}
Response: { message, ticket }
```

### List Tickets
```
GET /tickets
Auth Required: ✓
Query: ?page=1
Response: { tickets (paginated) }

Filters by role:
- CLIENT: Own tickets
- ENGINEER: Assigned tickets
- DELIVERY_MANAGER: Managed tickets
- ADMIN: All tickets
```

### Get Ticket by ID
```
GET /tickets/{id}
Auth Required: ✓
Response: { ticket }
```

### Get Ticket by Code
```
GET /tickets/code/{ticket_code}
Auth Required: ✓
Response: { ticket }
```

---

## 💳 Payment Endpoints

### Create Razorpay Order
```
POST /payments/create-order
Auth Required: ✓ (CLIENT)
Body: {
  "ticket_id": 1,
  "payment_type": "REVIEW|FINAL"
}
Response: { order, payment_id }

Note: REVIEW = ₹500 (fixed)
      FINAL = ticket.final_amount
```

### Get Payment Status
```
GET /payments/ticket/{ticket_id}
Auth Required: ✓ (CLIENT - own tickets)
Response: { payments[] }
```

---

## 👨‍💼 Engineer Endpoints

### Get My Tickets
```
GET /engineer/tickets
Auth Required: ✓ (ENGINEER)
Response: { tickets (paginated) }
```

### Get Pending Reviews
```
GET /engineer/reviews/pending
Auth Required: ✓ (ENGINEER)
Response: { tickets[] }
```

### Submit Review
```
POST /engineer/reviews/submit
Auth Required: ✓ (ENGINEER)
Body: {
  "ticket_id": 1,
  "root_cause": "Description...",
  "fix_plan": "Solution...",
  "estimated_hours": 4
}
Response: { message, review, ticket_status }
```

### Get My Tasks
```
GET /engineer/tasks
Auth Required: ✓ (ENGINEER)
Response: { tasks (paginated) }
```

### Get Pending Tasks
```
GET /engineer/tasks/pending
Auth Required: ✓ (ENGINEER)
Response: { tasks[] }
```

### Update Task Status
```
POST /engineer/tasks/update-status
Auth Required: ✓ (ENGINEER)
Body: {
  "task_id": 1,
  "status": "PENDING|IN_PROGRESS|COMPLETED"
}
Response: { message, task }

Note: When last task completed → ticket status = QA_IN_PROGRESS
```

---

## 👔 Delivery Manager Endpoints

### Get My Tickets
```
GET /delivery-manager/tickets
Auth Required: ✓ (DELIVERY_MANAGER)
Response: { tickets (paginated) }
```

### Get Pending Proposals
```
GET /delivery-manager/proposals/pending
Auth Required: ✓ (DELIVERY_MANAGER)
Response: { tickets[] }
Status: UNDER_REVIEW
```

### Send Proposal
```
POST /delivery-manager/proposals/send
Auth Required: ✓ (DELIVERY_MANAGER)
Body: {
  "ticket_id": 1,
  "final_amount": 25000
}
Response: { message, ticket, ticket_status }

Actions:
- Sets final_amount
- Updates status → PROPOSAL_SENT
- Activates chat
- Broadcasts to client via Pusher
```

---

## 💬 Chat Endpoints

### Get Chat by ID
```
GET /chats/{chat_id}
Auth Required: ✓
Response: { chat (with messages) }
```

### Get Chat by Ticket
```
GET /chats/ticket/{ticket_id}
Auth Required: ✓
Response: { chat (with messages) }
```

### Send Message
```
POST /chats/messages
Auth Required: ✓
Body (multipart/form-data):
{
  "chat_id": 1,
  "message_type": "TEXT|FILE",
  "message": "Hello!",
  "file": <file_input> (optional for FILE type)
}
Response: { message, chat_message }

Restrictions:
- Chat must be active (is_active = true)
- Ticket not CLOSED
- File max 5MB
- Only CLIENT, DELIVERY_MANAGER can send
- ENGINEER can read-only
```

### List Messages
```
GET /chats/{chat_id}/messages
Auth Required: ✓
Query: ?page=1
Response: { messages (paginated) }
```

### Pusher Authentication
```
POST /pusher/auth
Auth Required: ✓
Body: {
  "socket_id": "socket_id",
  "channel_name": "chat.{chat_id}"
}
Response: { auth_signature }
```

---

## 📋 Task Endpoints

### List Tasks for Ticket
```
GET /tasks/ticket/{ticket_id}
Auth Required: ✓
Response: { tasks[] }
```

---

## 🔄 Ticket Status Flow

```
PAYMENT_PENDING
    ↓ (Review payment webhook)
REVIEW_PENDING
    ↓ (Engineer submits review)
UNDER_REVIEW
    ↓ (Delivery manager sends proposal)
PROPOSAL_SENT
    ↓ (Final payment webhook)
IN_PROGRESS
    ↓ (All tasks completed)
QA_IN_PROGRESS
    ↓ (Manual: resolved)
RESOLVED
    ↓ (Manual: closed)
CLOSED
```

---

## ⏰ SLA Tracking

Automatic SLA breach logging in activity_logs:

| SLA | Duration | Trigger |
|-----|----------|---------|
| Review | 20 min | Review payment takes longer |
| Proposal | 30 min | Proposal sent after 30 min of review |
| Chat Reply | 15 min | Response to client message |

Query:
```sql
SELECT * FROM activity_logs 
WHERE sla_breach_at IS NOT NULL;
```

---

## 🛡️ Error Status Codes

| Code | Meaning |
|------|---------|
| 200 | ✓ Success |
| 201 | ✓ Created |
| 400 | ✗ Bad Request / Validation Error |
| 401 | ✗ Unauthorized (invalid/expired token) |
| 403 | ✗ Forbidden (insufficient permissions) |
| 404 | ✗ Not Found |
| 500 | ✗ Server Error |

---

## 📌 Payment Flow Example

```
1. CLIENT creates ticket
   Status: PAYMENT_PENDING

2. CLIENT initiates review payment
   POST /payments/create-order
   { ticket_id: 1, payment_type: "REVIEW" }
   → Get razorpay_order_id

3. Frontend opens Razorpay checkout
   Client pays ₹500

4. Razorpay webhook fires
   POST /webhooks/razorpay/payment
   ✓ Verify signature
   ✓ Mark review_fee_paid = true
   ✓ Assign engineer & delivery manager
   ✓ Create chat
   ✓ Status → REVIEW_PENDING

5. ENGINEER reviews ticket
   POST /engineer/reviews/submit
   Status → UNDER_REVIEW

6. DELIVERY_MANAGER sends proposal
   POST /delivery-manager/proposals/send
   Status → PROPOSAL_SENT
   Chat activated

7. CLIENT initiates final payment
   POST /payments/create-order
   { ticket_id: 1, payment_type: "FINAL" }
   → Get razorpay_order_id

8. Razorpay webhook fires
   ✓ Create 4 tasks
   ✓ Assign to engineer
   ✓ Status → IN_PROGRESS

9. ENGINEER completes tasks
   POST /engineer/tasks/update-status
   When all done → Status QA_IN_PROGRESS

10. ADMIN closes ticket
    Status → RESOLVED → CLOSED
```

---

## 🔐 Role Permissions Summary

```
ENDPOINT                          CLIENT  ENGINEER  DELIVERY_MGR  ADMIN
─────────────────────────────────────────────────────────────────────
POST /tickets                       ✓       ✗         ✗           ✓
GET  /tickets                       ✓*      ✓*        ✓*          ✓
POST /payments/create-order         ✓       ✗         ✗           ✗
POST /engineer/reviews/submit       ✗       ✓*        ✗           ✓
POST /delivery-manager/proposals    ✗       ✗         ✓*          ✓
POST /engineer/tasks/update-status  ✗       ✓*        ✗           ✓
POST /chats/messages                ✓       ✗         ✓           ✓
GET  /chats/{id}                    ✓       ✓         ✓           ✓

* = Own/Assigned resources only
```

---

## 📝 Common Request Examples

### Register as Client
```bash
curl -X POST http://localhost:8000/api/auth/register \
  -H "Content-Type: application/json" \
  -d '{
    "role": "CLIENT",
    "name": "John Doe",
    "email": "john@example.com",
    "phone": "9999999999",
    "password": "password123",
    "password_confirmation": "password123"
  }'
```

### Login
```bash
curl -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{
    "email": "john@example.com",
    "password": "password123"
  }'
```

### Create Ticket
```bash
curl -X POST http://localhost:8000/api/tickets \
  -H "Authorization: Bearer {TOKEN}" \
  -H "Content-Type: application/json" \
  -d '{
    "issue_type": "Bug Fix",
    "technology_stack": "Laravel",
    "urgency": "HIGH",
    "description": "Application crashes on login"
  }'
```

### Submit Engineer Review
```bash
curl -X POST http://localhost:8000/api/engineer/reviews/submit \
  -H "Authorization: Bearer {TOKEN}" \
  -H "Content-Type: application/json" \
  -d '{
    "ticket_id": 1,
    "root_cause": "Missing null check",
    "fix_plan": "Add validation logic",
    "estimated_hours": 4
  }'
```

### Send Proposal
```bash
curl -X POST http://localhost:8000/api/delivery-manager/proposals/send \
  -H "Authorization: Bearer {TOKEN}" \
  -H "Content-Type: application/json" \
  -d '{
    "ticket_id": 1,
    "final_amount": 25000
  }'
```

### Send Chat Message
```bash
curl -X POST http://localhost:8000/api/chats/messages \
  -H "Authorization: Bearer {TOKEN}" \
  -H "Content-Type: application/json" \
  -d '{
    "chat_id": 1,
    "message_type": "TEXT",
    "message": "Here is the solution..."
  }'
```

---

**Last Updated**: December 29, 2025  
**Version**: 1.0.0
