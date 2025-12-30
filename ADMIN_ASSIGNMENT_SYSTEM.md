# 🎯 ADMIN TICKET & TASK ASSIGNMENT SYSTEM

## ✅ What Was Created

A complete **AdminAssignmentController** with endpoints for admins to manually assign and reassign engineers and delivery managers to tickets, and assign engineers to tasks.

---

## 📍 Available Endpoints

### **Ticket Assignment**

```
POST   /api/admin/tickets/assign              → Assign engineer & DM to ticket
POST   /api/admin/tickets/{id}/reassign       → Reassign engineer/DM to ticket
```

### **Task Assignment**

```
POST   /api/admin/tasks/assign                → Assign task to engineer
```

### **Available Users (for Assignment Selection)**

```
GET    /api/admin/available-engineers        → List all engineers with workload
GET    /api/admin/available-delivery-managers → List all delivery managers with workload
```

All endpoints require **ADMIN role** + JWT token.

---

## 📋 Features

### **1. Assign Ticket (Initial Assignment)**
```bash
POST /api/admin/tickets/assign
```

**Request:**
```json
{
  "ticket_id": 1,
  "engineer_id": 2,
  "delivery_manager_id": 3
}
```

**What it does:**
- ✅ Assigns engineer & delivery manager to ticket
- ✅ Changes ticket status to REVIEW_PENDING
- ✅ Creates inactive chat for communication
- ✅ Validates that engineer and DM have correct roles
- ✅ Prevents double assignment

**Response (200):**
```json
{
  "message": "Ticket assigned successfully",
  "ticket": {
    "id": 1,
    "ticket_code": "TKT-20241229-001",
    "assigned_engineer_id": 2,
    "delivery_manager_id": 3,
    "status": "REVIEW_PENDING",
    "assignedEngineer": {...},
    "deliveryManager": {...}
  }
}
```

---

### **2. Reassign Ticket**
```bash
POST /api/admin/tickets/{id}/reassign
```

**Request:**
```json
{
  "engineer_id": 5,
  "delivery_manager_id": 4
}
```

**What it does:**
- ✅ Update engineer and/or delivery manager (one or both)
- ✅ Can change assignment mid-project
- ✅ Validates roles before assignment
- ✅ Returns which fields were updated

**Response (200):**
```json
{
  "message": "Ticket reassigned successfully",
  "ticket": {...},
  "updated_fields": ["assigned_engineer_id", "delivery_manager_id"]
}
```

---

### **3. Assign Task**
```bash
POST /api/admin/tasks/assign
```

**Request:**
```json
{
  "task_id": 1,
  "engineer_id": 2
}
```

**What it does:**
- ✅ Assign/reassign task to engineer
- ✅ Used when tasks need to be redistributed
- ✅ Validates engineer role
- ✅ Returns updated task

**Response (200):**
```json
{
  "message": "Task assigned successfully",
  "task": {
    "id": 1,
    "ticket_id": 1,
    "assigned_to": 2,
    "title": "Issue Analysis",
    "status": "PENDING",
    "assignee": {...}
  }
}
```

---

### **4. Get Available Engineers**
```bash
GET /api/admin/available-engineers?page=1
```

**What it returns:**
- ✅ List of all engineers
- ✅ Count of assigned tickets
- ✅ Count of active tasks (PENDING/IN_PROGRESS)
- ✅ Helps admin choose engineer with lighter workload
- ✅ Paginated (15 per page)

**Response (200):**
```json
{
  "message": "Engineers retrieved successfully",
  "engineers": [
    {
      "id": 2,
      "name": "John Engineer",
      "email": "engineer@example.com",
      "role": "ENGINEER",
      "assigned_tickets_count": 3,
      "active_tasks_count": 5
    },
    {
      "id": 5,
      "name": "Jane Engineer",
      "email": "jane@example.com",
      "role": "ENGINEER",
      "assigned_tickets_count": 1,
      "active_tasks_count": 2
    }
  ],
  "meta": {
    "current_page": 1,
    "total": 5
  }
}
```

---

### **5. Get Available Delivery Managers**
```bash
GET /api/admin/available-delivery-managers?page=1
```

**What it returns:**
- ✅ List of all delivery managers
- ✅ Count of assigned tickets
- ✅ Helps admin distribute work evenly
- ✅ Paginated (15 per page)

**Response (200):**
```json
{
  "message": "Delivery managers retrieved successfully",
  "delivery_managers": [
    {
      "id": 3,
      "name": "Bob Manager",
      "email": "bob@example.com",
      "role": "DELIVERY_MANAGER",
      "assigned_tickets_count": 2
    }
  ],
  "meta": {
    "current_page": 1,
    "total": 2
  }
}
```

---

## 🔐 Security

✅ **JWT Token Required** - All endpoints
✅ **Admin Role Required** - All endpoints use `middleware('role:ADMIN')`
✅ **Role Validation** - Verifies selected users have correct role
✅ **Authorization Checks** - Only admins can assign

---

## ⚠️ Error Responses

### 403 - Forbidden (Not Admin)
```json
{
  "message": "Forbidden: Only admins can assign tickets"
}
```

### 400 - Invalid User Role
```json
{
  "message": "Invalid assignment: Selected user is not an engineer",
  "user_id": 5,
  "role": "DELIVERY_MANAGER"
}
```

### 400 - Already Assigned
```json
{
  "message": "Ticket is already assigned",
  "current_engineer_id": 2,
  "current_delivery_manager_id": 3
}
```

### 404 - Not Found
```json
{
  "message": "Ticket or Engineer not found"
}
```

### 422 - Validation Error
```json
{
  "message": "Validation failed",
  "errors": {
    "engineer_id": ["The engineer_id field is required"]
  }
}
```

---

## 📊 Workflow Examples

### **Scenario 1: Initial Ticket Assignment**

1. Admin gets available engineers/managers:
```bash
GET /api/admin/available-engineers
```

2. Admin chooses engineer with least workload and assigns:
```bash
POST /api/admin/tickets/assign
{
  "ticket_id": 1,
  "engineer_id": 2,    # Engineer with only 1 task
  "delivery_manager_id": 3
}
```

3. Ticket status changes: `PAYMENT_PENDING` → `REVIEW_PENDING`
4. Engineer gets notification and can start review
5. Chat is created for later communication

---

### **Scenario 2: Engineer Change (Reassignment)**

Engineer 2 is overloaded, reassign to Engineer 5:

```bash
POST /api/admin/tickets/1/reassign
{
  "engineer_id": 5
}
```

Only engineer is changed, delivery manager stays the same.

---

### **Scenario 3: Redistribute Task**

Task is stuck, reassign to another engineer:

```bash
POST /api/admin/tasks/assign
{
  "task_id": 5,
  "engineer_id": 4
}
```

Task status and progress remain, only engineer changes.

---

## 🔄 Assignment Flow

```
TICKET LIFECYCLE WITH ASSIGNMENT
═════════════════════════════════

1. CLIENT creates ticket
   └─ Status: PAYMENT_PENDING

2. CLIENT pays for review
   └─ Webhook triggers

3. ADMIN (OR WEBHOOK) assigns engineer + DM
   └─ Status: REVIEW_PENDING
   └─ Chat created (inactive)

4. ENGINEER submits review
   └─ Status: UNDER_REVIEW

5. DM sends proposal & activates chat
   └─ Status: PROPOSAL_SENT
   └─ Chat becomes ACTIVE

6. CLIENT approves proposal
   └─ Final payment

7. WEBHOOK assigns tasks to engineer
   └─ Status: IN_PROGRESS
   └─ 4 tasks created

8. ENGINEER completes tasks
   └─ Status: QA_IN_PROGRESS

9. QA Team approves
   └─ Status: COMPLETED
```

---

## 🗂️ Files Updated

1. **Created:** `app/Http/Controllers/Api/AdminAssignmentController.php`
   - 5 public methods
   - Full Swagger annotations
   - Complete error handling

2. **Updated:** `routes/api.php`
   - Added import for `AdminAssignmentController`
   - Added 5 new routes under `/api/admin` prefix
   - All routes protected with ADMIN role middleware

---

## 🧪 Testing in Swagger UI

1. Visit: `http://localhost:8000/api/documentation`
2. Look for **"Admin Assignment"** tag
3. You'll see all 5 endpoints listed
4. Click "Try it out" on any endpoint
5. Paste your **ADMIN** JWT token in Authorize
6. Test!

---

## 📊 Complete Endpoint Reference

| Method | Route | Description | Auth | Role |
|--------|-------|-------------|------|------|
| POST | `/api/admin/tickets/assign` | Assign engineer & DM to ticket | ✅ | ADMIN |
| POST | `/api/admin/tickets/{id}/reassign` | Reassign engineer/DM | ✅ | ADMIN |
| POST | `/api/admin/tasks/assign` | Assign task to engineer | ✅ | ADMIN |
| GET | `/api/admin/available-engineers` | List engineers with workload | ✅ | ADMIN |
| GET | `/api/admin/available-delivery-managers` | List DMs with workload | ✅ | ADMIN |

---

## 🚀 Next Steps

1. **Regenerate Swagger:**
   ```bash
   php artisan l5-swagger:generate
   ```

2. **Test Assignment Flow:**
   - Create ticket as CLIENT
   - Pay for review (via webhook)
   - Use `/api/admin/available-engineers` to see workload
   - Use POST `/api/admin/tickets/assign` to manually assign
   - Verify engineer can now see ticket

3. **Optional Enhancements:**
   - Add assignment history/audit log
   - Add skill-based assignment
   - Add automatic load balancing
   - Add performance metrics per engineer

---

**Status:** ✅ Complete and Ready to Use
**Total Endpoints:** 5 new endpoints added
**Security:** Admin role required on all endpoints
