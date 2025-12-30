# Pusher Real-Time Chat System - Complete Guide

## Table of Contents
1. [System Overview](#system-overview)
2. [How Chat System Works](#how-chat-system-works)
3. [Chat States: Enabled vs Locked](#chat-states-enabled-vs-locked)
4. [Database Schema](#database-schema)
5. [API Endpoints](#api-endpoints)
6. [Real-Time Flow with Pusher](#real-time-flow-with-pusher)
7. [Enable/Disable Chat](#enabledisable-chat)
8. [Step-by-Step Integration Guide](#step-by-step-integration-guide)
9. [Configuration](#configuration)
10. [Testing](#testing)

---

## System Overview

The chat system is a **real-time messaging platform** built on **Pusher** that enables clients, engineers, and delivery managers to communicate about support tickets.

### Key Features
- ✅ Real-time message delivery via Pusher WebSocket
- ✅ Text and file uploads support (max 5MB)
- ✅ Chat activation/deactivation control
- ✅ Role-based message sending permissions
- ✅ System messages for audit trail
- ✅ Channel-based Pusher architecture
- ✅ Optional (can work with Pusher disabled)

### Who Can Chat?
| Role | Send Messages | Read Messages |
|------|---------------|---------------|
| **Client** | ✅ Yes | ✅ Yes |
| **Delivery Manager** | ✅ Yes | ✅ Yes |
| **Engineer** | ❌ No (Read-Only) | ✅ Yes |
| **Admin** | ❌ No | ❌ No |

---

## How Chat System Works

### Chat Lifecycle Flow

```
1. TICKET CREATED
   └─> Client creates ticket
   
2. CLIENT PAYS REVIEW FEE (₹500)
   └─> Webhook processes payment
   └─> Chat created with is_active = FALSE (INACTIVE)
   └─> Engineer & Delivery Manager assigned
   
3. ENGINEER SUBMITS REVIEW
   └─> Review submitted with fix plan
   
4. DELIVERY MANAGER SUBMITS PROPOSAL
   └─> Final amount determined
   └─> Chat is ACTIVATED (is_active = TRUE) ✅
   └─> System message: "Proposal has been sent. You can now communicate..."
   └─> Pusher broadcasts: chat.activated event
   
5. CLIENT & DELIVERY MANAGER CAN NOW CHAT
   └─> Text messages ✅
   └─> File uploads ✅
   └─> Engineer watches read-only ✅
   
6. CLIENT PAYS FINAL AMOUNT
   └─> Webhook processes payment
   └─> Ticket status = IN_PROGRESS
   └─> 4 default tasks created
   
7. TICKET CLOSED
   └─> Chat automatically LOCKED (is_active = FALSE)
   └─> No more messages can be sent
   └─> Status becomes CLOSED
```

### Key Points

1. **Chat Creation Timing:** Chat is created AFTER review payment, NOT before
2. **Default State:** New chats start as INACTIVE (is_active = false)
3. **Activation Trigger:** Chat activates when delivery manager submits proposal
4. **Automatic Locking:** Chat locks when ticket is CLOSED
5. **Read-Only Access:** Engineer can read all messages but cannot send

---

## Chat States: Enabled vs Locked

### ENABLED Chat (is_active = true)
A chat is **ENABLED** when:
- `Chat.is_active = true` ✅ AND
- `Ticket.status ≠ CLOSED` ✅

**What you can do:**
- ✅ Send text messages
- ✅ Upload files
- ✅ Receive real-time updates via Pusher
- ✅ View message history

**When enabled:** After delivery manager sends proposal

### LOCKED Chat (is_active = false OR Ticket.status = CLOSED)
A chat is **LOCKED** when:
- `Chat.is_active = false` ❌ OR
- `Ticket.status = CLOSED` ❌

**What you cannot do:**
- ❌ Send any messages (error: "Chat is locked")
- ❌ Upload files
- ❌ Create new messages

**Still possible:**
- ✅ Read existing messages (view history)
- ✅ Receive broadcasts about other changes
- ✅ View old conversations

### Chat Lock Logic
```php
// In Chat.php model
public function isLocked(): bool
{
    return !$this->is_active || $this->ticket->status->value === 'CLOSED';
}
```

---

## Database Schema

### Chat Table
```sql
CREATE TABLE chats (
    id INT PRIMARY KEY AUTO_INCREMENT,
    ticket_id INT NOT NULL UNIQUE,
    is_active BOOLEAN DEFAULT false,
    created_at TIMESTAMP,
    updated_at TIMESTAMP,
    
    FOREIGN KEY (ticket_id) REFERENCES tickets(id)
);
```

**Fields:**
- `id`: Unique chat identifier
- `ticket_id`: Link to specific ticket (1:1 relationship)
- `is_active`: Controls if chat can receive new messages
- `created_at`: When chat was created
- `updated_at`: Last modification timestamp

### ChatMessage Table
```sql
CREATE TABLE chat_messages (
    id INT PRIMARY KEY AUTO_INCREMENT,
    chat_id INT NOT NULL,
    sender_id INT NOT NULL,
    message_type ENUM('TEXT', 'FILE', 'SYSTEM'),
    message TEXT NOT NULL,
    file_url VARCHAR(255),
    created_at TIMESTAMP,
    updated_at TIMESTAMP,
    
    FOREIGN KEY (chat_id) REFERENCES chats(id),
    FOREIGN KEY (sender_id) REFERENCES users(id)
);
```

**Fields:**
- `id`: Unique message identifier
- `chat_id`: Which chat this message belongs to
- `sender_id`: Who sent this message (User ID)
- `message_type`: Type of message (TEXT, FILE, or SYSTEM)
- `message`: The actual message content
- `file_url`: URL to uploaded file (if FILE type)
- `created_at`: Message timestamp
- `updated_at`: Last edit timestamp

**Message Types:**
- `TEXT`: Regular text message from user
- `FILE`: File attachment with message
- `SYSTEM`: Automatic message (e.g., "Chat activated", "Proposal sent")

---

## API Endpoints

### 1. Get Chat by ID
Retrieve a specific chat with all its messages.

**Endpoint:**
```
GET /api/chats/{id}
```

**Authentication:** ✅ Required (JWT Bearer Token)

**Parameters:**
```
{id} = Chat ID (integer)
```

**Request Headers:**
```
Authorization: Bearer YOUR_JWT_TOKEN
Content-Type: application/json
```

**Response (200 OK):**
```json
{
  "chat": {
    "id": 1,
    "ticket_id": 1,
    "is_active": true,
    "created_at": "2025-12-29 10:00:00",
    "updated_at": "2025-12-29 14:30:00",
    "messages": [
      {
        "id": 1,
        "chat_id": 1,
        "sender_id": 2,
        "message_type": "TEXT",
        "message": "Hello, what's the status?",
        "file_url": null,
        "sender": {
          "id": 2,
          "name": "Raj Kumar",
          "email": "raj@example.com",
          "role": "DELIVERY_MANAGER"
        },
        "created_at": "2025-12-29 10:05:00"
      },
      {
        "id": 2,
        "chat_id": 1,
        "sender_id": 1,
        "message_type": "FILE",
        "message": "Here's the documentation",
        "file_url": "http://localhost:8000/storage/chat_files/1/doc.pdf",
        "sender": {
          "id": 1,
          "name": "John Doe",
          "email": "john@example.com",
          "role": "CLIENT"
        },
        "created_at": "2025-12-29 10:10:00"
      }
    ]
  }
}
```

**Error Responses:**
- `403 Forbidden`: User doesn't have permission to view this chat
- `404 Not Found`: Chat doesn't exist

---

### 2. Get Chat by Ticket ID
Retrieve chat for a specific ticket.

**Endpoint:**
```
GET /api/chats/ticket/{ticket_id}
```

**Authentication:** ✅ Required (JWT Bearer Token)

**Parameters:**
```
{ticket_id} = Ticket ID (integer)
```

**Request Headers:**
```
Authorization: Bearer YOUR_JWT_TOKEN
Content-Type: application/json
```

**Response (200 OK):**
```json
{
  "chat": {
    "id": 1,
    "ticket_id": 1,
    "is_active": true,
    "messages": [...]
  }
}
```

**Error Responses:**
- `403 Forbidden`: User doesn't have permission to view this ticket's chat
- `404 Not Found`: No chat exists for this ticket (chat not yet created)

---

### 3. Send Chat Message
Send a text or file message to a chat.

**Endpoint:**
```
POST /api/chats/messages
```

**Authentication:** ✅ Required (JWT Bearer Token)

**Content-Type:** 
```
multipart/form-data (for file uploads)
application/json (for text only)
```

**Request Body:**
```json
{
  "chat_id": 1,
  "message_type": "TEXT",
  "message": "This is my message"
}
```

**For File Upload:**
```
Form Data:
  chat_id: 1
  message_type: FILE
  message: "Here's my attachment"
  file: <binary file data> (max 5MB)
```

**Supported File Types:**
- All file types (max 5MB)
- PDF, DOC, DOCX, XLS, XLSX, PNG, JPG, GIF, ZIP, RAR, etc.

**Response (201 Created):**
```json
{
  "message": "Message sent successfully",
  "chat_message": {
    "id": 5,
    "chat_id": 1,
    "sender_id": 1,
    "message_type": "TEXT",
    "message": "This is my message",
    "file_url": null,
    "sender": {
      "id": 1,
      "name": "John Doe",
      "email": "john@example.com",
      "role": "CLIENT"
    },
    "created_at": "2025-12-29 15:00:00"
  }
}
```

**Permission Rules:**
- ✅ CLIENT can send
- ✅ DELIVERY_MANAGER can send
- ❌ ENGINEER cannot send (read-only)
- ❌ ADMIN cannot send

**Chat Lock Validation:**
- ❌ Cannot send if chat is not active (is_active = false)
- ❌ Cannot send if ticket is CLOSED

**Error Responses:**
- `400 Bad Request`: Chat is locked
- `403 Forbidden`: No permission to send messages in this chat
- `404 Not Found`: Chat doesn't exist
- `422 Unprocessable Entity`: Invalid message type or file too large

**cURL Example:**
```bash
# Text Message
curl -X POST http://localhost:8000/api/chats/messages \
  -H "Authorization: Bearer YOUR_JWT_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "chat_id": 1,
    "message_type": "TEXT",
    "message": "Hello team!"
  }'

# File Upload
curl -X POST http://localhost:8000/api/chats/messages \
  -H "Authorization: Bearer YOUR_JWT_TOKEN" \
  -F "chat_id=1" \
  -F "message_type=FILE" \
  -F "message=Important document" \
  -F "file=@/path/to/document.pdf"
```

---

### 4. List Chat Messages
Get paginated message history for a chat.

**Endpoint:**
```
GET /api/chats/{chat_id}/messages
```

**Authentication:** ✅ Required (JWT Bearer Token)

**Parameters:**
```
{chat_id} = Chat ID (integer)
?page = Page number (optional, default=1)
```

**Query String Example:**
```
GET /api/chats/1/messages?page=1
```

**Response (200 OK):**
```json
{
  "messages": {
    "current_page": 1,
    "data": [
      {
        "id": 1,
        "chat_id": 1,
        "sender_id": 2,
        "message_type": "TEXT",
        "message": "Hello!",
        "file_url": null,
        "sender": {
          "id": 2,
          "name": "Raj Kumar",
          "role": "DELIVERY_MANAGER"
        },
        "created_at": "2025-12-29 10:05:00"
      }
    ],
    "first_page_url": "http://localhost:8000/api/chats/1/messages?page=1",
    "from": 1,
    "last_page": 2,
    "last_page_url": "http://localhost:8000/api/chats/1/messages?page=2",
    "next_page_url": "http://localhost:8000/api/chats/1/messages?page=2",
    "path": "http://localhost:8000/api/chats/1/messages",
    "per_page": 50,
    "prev_page_url": null,
    "to": 50,
    "total": 95
  }
}
```

**Pagination:**
- **50 messages per page** by default
- Pages start from 1
- Use `page` query parameter to navigate

**Error Responses:**
- `403 Forbidden`: User doesn't have permission to view messages
- `404 Not Found`: Chat doesn't exist

---

### 5. Pusher Authentication
Authenticate client-side WebSocket connection to Pusher.

**Endpoint:**
```
POST /api/pusher/auth
```

**Authentication:** ✅ Required (JWT Bearer Token)

**Request Body:**
```json
{
  "socket_id": "1234567890.1234567890",
  "channel_name": "chat.1"
}
```

**Response (200 OK):**
```json
{
  "auth": "YOUR_PUSHER_KEY:signature_hash"
}
```

**How It Works:**
1. Client-side Pusher.js generates a socket_id
2. Client requests authentication for channel "chat.{chat_id}"
3. Backend verifies user has access to that chat
4. Backend returns auth token with signature
5. Client uses token to subscribe to Pusher channel
6. Real-time events start flowing

**Error Responses:**
- `400 Bad Request`: Missing socket_id or channel_name
- `403 Forbidden`: User doesn't have access to this chat
- `404 Not Found`: Chat doesn't exist

**Note:** This endpoint is called automatically by Pusher.js when subscribing. You typically don't call it manually.

---

## Real-Time Flow with Pusher

### Pusher Architecture

**Channel Structure:**
```
chat.{chat_id}
├─ message.sent
├─ chat.activated
├─ chat.deactivated
└─ ticket.updated
```

Each chat gets its own **private channel** named `chat.{chat_id}`.

### How Real-Time Messages Work

#### Step 1: Client Sends Message via API
```bash
POST /api/chats/messages
{
  "chat_id": 1,
  "message_type": "TEXT",
  "message": "Hello everyone!"
}
```

#### Step 2: Backend Processes and Saves
```php
// In ChatController.php
$message = ChatMessage::create([
    'chat_id' => $chat->id,
    'sender_id' => $user->id,
    'message_type' => MessageType::TEXT,
    'message' => $request->message,
    'file_url' => null,
]);
```

#### Step 3: Backend Broadcasts to Pusher
```php
// In PusherService.php
$this->pusher->trigger(
    'chat.1',  // channel name
    'message.sent',  // event name
    [
        'id' => 1,
        'chat_id' => 1,
        'sender_id' => 2,
        'sender_name' => 'John Doe',
        'message_type' => 'TEXT',
        'message' => 'Hello everyone!',
        'file_url' => null,
        'created_at' => '2025-12-29T15:00:00Z'
    ]
);
```

#### Step 4: Real-Time Delivery
```
Pusher Cloud
    ↓
All connected clients on channel chat.1
    ↓
├─ Client's WebSocket (hears own message + other's messages)
├─ Delivery Manager's WebSocket (hears all messages)
└─ Engineer's WebSocket (hears all messages read-only)
```

#### Step 5: Frontend Updates UI
```javascript
// Client-side Echo/Pusher.js
Echo.channel('chat.1')
    .listen('.message.sent', (event) => {
        // Add message to UI immediately
        console.log('New message:', event);
        addMessageToChat(event);
    });
```

### Pusher Events Explained

#### Event 1: `message.sent`
Triggered when someone sends a message.

**Event Data:**
```json
{
  "id": 5,
  "chat_id": 1,
  "sender_id": 2,
  "sender_name": "John Doe",
  "message_type": "TEXT",
  "message": "Hello everyone!",
  "file_url": null,
  "created_at": "2025-12-29T15:00:00Z"
}
```

**Who Receives:**
- All users viewing chat.1 (Client, Delivery Manager, Engineer)

---

#### Event 2: `chat.activated`
Triggered when chat is activated (proposal sent).

**Event Data:**
```json
{
  "chat_id": 1,
  "is_active": true
}
```

**When Triggered:**
- Delivery manager submits proposal
- Chat status changes from inactive to active

**Who Receives:**
- All users related to the ticket

**Frontend Action:**
- Enable "Send Message" button
- Show notification: "Chat is now active"

---

#### Event 3: `chat.deactivated`
Triggered when chat is deactivated (ticket closed).

**Event Data:**
```json
{
  "chat_id": 1,
  "is_active": false
}
```

**When Triggered:**
- Ticket status becomes CLOSED
- Chat is automatically locked

**Who Receives:**
- All users related to the ticket

**Frontend Action:**
- Disable "Send Message" button
- Show notification: "Chat is locked"

---

## Enable/Disable Chat

### Automatic Chat Enable Lifecycle

**Chat is AUTOMATICALLY ENABLED when:**
1. Delivery manager submits proposal with final amount
2. `ProposalController` → `submitProposal()` method
3. Calls `TicketService::activateChat()`
4. Sets `Chat.is_active = true`
5. Broadcasts `chat.activated` event

**Code Reference:**
```php
// In TicketService.php
public function activateChat(Chat $chat, Ticket $ticket, PusherService $pusherService): bool
{
    $chat->activate();  // Sets is_active = true and saves
    
    // Broadcast activation event
    $pusherService->broadcastChatActivated($chat);
    
    // Send system message
    $this->sendSystemMessage(
        $chat,
        "Proposal has been sent. You can now communicate with the delivery manager."
    );
    
    return true;
}
```

### Automatic Chat Disable Lifecycle

**Chat is AUTOMATICALLY DISABLED when:**
1. Ticket status changes to CLOSED
2. Either:
   - Customer completes work and marks as done
   - Support period expires
   - Admin manually closes

**Code Reference:**
```php
// In Chat.php model
public function isLocked(): bool
{
    return !$this->is_active || $this->ticket->status->value === 'CLOSED';
}
```

### Manual Enable/Disable (If Needed)

**Enable Chat Manually:**
```php
$chat = Chat::find(1);
$chat->activate();  // Sets is_active = true

// Broadcast if Pusher is enabled
$pusherService->broadcastChatActivated($chat);
```

**Disable Chat Manually:**
```php
$chat = Chat::find(1);
$chat->deactivate();  // Sets is_active = false

// Broadcast if Pusher is enabled
$pusherService->broadcastChatDeactivated($chat);
```

---

## Step-by-Step Integration Guide

### For Developers Integrating Frontend

#### Step 1: Install Pusher Client Library
```bash
npm install pusher-js laravel-echo
```

#### Step 2: Configure Echo (JavaScript)
In `resources/js/bootstrap.js`:
```javascript
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

window.Echo = new Echo({
    broadcaster: 'pusher',
    key: import.meta.env.VITE_PUSHER_APP_KEY,
    cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER,
    encrypted: true,
    authEndpoint: '/api/pusher/auth',
});
```

#### Step 3: Initialize Chat on Page Load
```javascript
// Get chat by ticket
async function loadChat(ticketId) {
    const response = await fetch(`/api/chats/ticket/${ticketId}`, {
        headers: {
            'Authorization': `Bearer ${localStorage.getItem('token')}`
        }
    });
    
    const { chat } = await response.json();
    displayChatMessages(chat.messages);
    subscribeToRealTimeUpdates(chat.id);
}

function displayChatMessages(messages) {
    messages.forEach(msg => {
        addMessageToUI(msg);
    });
}
```

#### Step 4: Subscribe to Real-Time Channel
```javascript
function subscribeToRealTimeUpdates(chatId) {
    window.Echo
        .private(`chat.${chatId}`)
        .listen('.message.sent', (event) => {
            // New message received in real-time
            addMessageToUI(event);
        })
        .listen('.chat.activated', (event) => {
            // Chat was activated
            enableMessageInput();
            showNotification('Chat is now active!');
        })
        .listen('.chat.deactivated', (event) => {
            // Chat was locked
            disableMessageInput();
            showNotification('Chat is now locked.');
        });
}
```

#### Step 5: Send Message
```javascript
async function sendMessage(chatId, messageText) {
    const formData = new FormData();
    formData.append('chat_id', chatId);
    formData.append('message_type', 'TEXT');
    formData.append('message', messageText);
    
    const response = await fetch('/api/chats/messages', {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${localStorage.getItem('token')}`
        },
        body: formData
    });
    
    const { chat_message } = await response.json();
    console.log('Message sent:', chat_message);
    // Message will also arrive via Pusher real-time event
}
```

#### Step 6: Send File
```javascript
async function sendFile(chatId, file, message) {
    const formData = new FormData();
    formData.append('chat_id', chatId);
    formData.append('message_type', 'FILE');
    formData.append('message', message);
    formData.append('file', file);
    
    const response = await fetch('/api/chats/messages', {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${localStorage.getItem('token')}`
        },
        body: formData
    });
    
    const { chat_message } = await response.json();
    console.log('File sent:', chat_message);
}
```

#### Step 7: Handle Chat State Display
```javascript
function updateChatUI(chat) {
    if (chat.is_active) {
        // Chat is enabled
        document.getElementById('messageInput').disabled = false;
        document.getElementById('sendButton').disabled = false;
        document.getElementById('chatStatus').textContent = 'Chat Active ✓';
    } else {
        // Chat is locked
        document.getElementById('messageInput').disabled = true;
        document.getElementById('sendButton').disabled = true;
        document.getElementById('chatStatus').textContent = 'Chat Locked';
    }
}
```

---

## Configuration

### Enable/Disable Pusher (Optional)

Pusher is **completely optional**. Chat works without it using polling.

**With Pusher (Real-time):**
```env
# .env
BROADCAST_DRIVER=pusher
PUSHER_ENABLED=true
PUSHER_APP_ID=YOUR_APP_ID
PUSHER_APP_KEY=YOUR_APP_KEY
PUSHER_APP_SECRET=YOUR_APP_SECRET
PUSHER_APP_CLUSTER=mt1
```

**Without Pusher (Polling):**
```env
# .env
BROADCAST_DRIVER=null
PUSHER_ENABLED=false
```

When disabled:
- Messages still save to database ✅
- Endpoints still work ✅
- No real-time updates ❌ (need to refresh or poll)

### Database Setup
```bash
php artisan migrate
```

This creates `chats` and `chat_messages` tables.

### Storage Setup (For File Uploads)
```bash
php artisan storage:link
```

Creates symlink so uploaded files are accessible at `/storage/chat_files/`

---

## Testing

### Test with cURL

#### 1. Create Chat (Automatically done via webhook)
Chat is created automatically when review payment is processed.

#### 2. Get Chat Messages
```bash
curl -X GET "http://localhost:8000/api/chats/1" \
  -H "Authorization: Bearer YOUR_JWT_TOKEN" \
  -H "Content-Type: application/json"
```

#### 3. Send Text Message
```bash
curl -X POST "http://localhost:8000/api/chats/messages" \
  -H "Authorization: Bearer YOUR_JWT_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "chat_id": 1,
    "message_type": "TEXT",
    "message": "Hello!"
  }'
```

#### 4. Upload File
```bash
curl -X POST "http://localhost:8000/api/chats/messages" \
  -H "Authorization: Bearer YOUR_JWT_TOKEN" \
  -F "chat_id=1" \
  -F "message_type=FILE" \
  -F "message=Check this out" \
  -F "file=@/path/to/file.pdf"
```

#### 5. Paginate Messages
```bash
curl -X GET "http://localhost:8000/api/chats/1/messages?page=2" \
  -H "Authorization: Bearer YOUR_JWT_TOKEN"
```

### Test with Postman

1. **Import Collection:**
   - Open Postman
   - Click "Import"
   - Use Swagger UI endpoint: `http://localhost:8000/api/docs.json`

2. **Set Authorization:**
   - Get JWT token from login endpoint
   - Set in Postman Authorization tab → Bearer Token

3. **Test Endpoints:**
   - Try each chat endpoint
   - Monitor responses
   - Check database changes

### Check Database

**View Chats:**
```sql
SELECT * FROM chats;
```

**View Messages:**
```sql
SELECT cm.*, u.name as sender_name 
FROM chat_messages cm
JOIN users u ON cm.sender_id = u.id
ORDER BY cm.created_at DESC;
```

**Check Message Counts:**
```sql
SELECT chat_id, COUNT(*) as message_count
FROM chat_messages
GROUP BY chat_id;
```

---

## Message Type Reference

### TEXT Messages
- Regular user messages
- Appear immediately in chat
- Can be from Client or Delivery Manager
- Example: "Can you prioritize this issue?"

### FILE Messages
- Messages with attachments
- File stored in `/storage/chat_files/{chat_id}/`
- file_url points to accessible URL
- Max 5MB per file
- Example: "Here's the detailed report"

### SYSTEM Messages
- Automatic messages generated by system
- Examples:
  - "Proposal has been sent..."
  - "Chat has been activated"
  - "Chat has been locked"
- sender_id points to system user or ticket client
- Cannot be manually created by users

---

## Common Issues & Solutions

### Issue: Chat is Locked
**Problem:** Can't send messages, getting "Chat is locked" error

**Causes:**
1. Chat is not active (`is_active = false`)
2. Ticket is CLOSED
3. Delivery manager hasn't sent proposal yet

**Solution:**
- Check chat status: `SELECT is_active FROM chats WHERE id=1;`
- Check ticket status: `SELECT status FROM tickets WHERE id=1;`
- Wait for delivery manager to submit proposal

### Issue: Pusher Not Working
**Problem:** Real-time messages not updating

**Solution:**
1. Verify Pusher credentials in .env
2. Check PUSHER_ENABLED=true
3. Check browser console for WebSocket errors
4. Verify chat subscription happened
5. Fallback to polling if Pusher disabled

### Issue: File Upload Fails
**Problem:** Getting error when uploading file

**Causes:**
1. File size > 5MB
2. Storage directory not writable
3. message_type must be "FILE"

**Solution:**
```bash
# Fix storage permissions
chmod -R 775 storage/

# Create symlink
php artisan storage:link

# Verify file is under 5MB
ls -lh /path/to/file
```

### Issue: Engineer Can Send Messages
**Problem:** Engineer shouldn't be able to send

**Check:**
```php
// In AuthorizationService
if ($user->role === 'ENGINEER') {
    return false; // Engineer can't send
}
```

Verify `SendChatMessageRequest` validation rules.

---

## Summary

| Feature | Details |
|---------|---------|
| **Real-Time** | Powered by Pusher WebSocket |
| **Chat Creation** | After review payment (automatic) |
| **Default State** | Inactive (is_active = false) |
| **Activation** | When delivery manager sends proposal |
| **Locking** | When ticket is CLOSED |
| **Message Types** | TEXT, FILE, SYSTEM |
| **Who Can Send** | Client, Delivery Manager |
| **Who Can Read** | Client, Delivery Manager, Engineer |
| **File Limit** | 5MB per file |
| **Optional** | Can work without Pusher |
| **Storage** | `/storage/chat_files/` |

---

## Questions?

For more details:
- Check `ChatController.php` for endpoint implementation
- Check `PusherService.php` for real-time mechanics
- Check `Chat.php` model for business logic
- Check routes in `routes/api.php`

Happy chatting! 🚀
