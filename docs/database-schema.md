# Database Schema Design

## Tables

### users
- id
- name
- email
- password
- timestamps

Used for authentication and task assignment.

---

### projects
- id
- owner_user_id (FK → users.id)
- name
- description
- status
- timestamps

Represents a logical container for tasks.

Index:
- owner_user_id

---

### tasks
- id
- project_id (FK → projects.id)
- title
- description
- due_at
- priority (low, medium, high)
- status
- timestamps

Index:
- project_id

---

### task_assignees (pivot)
- task_id (FK)
- user_id (FK)

Composite index:
- (task_id, user_id)

---

### labels
- id
- name (unique)
- timestamps

Used to categorize tasks.

---

### task_labels (pivot)
- task_id
- label_id

Composite index:
- (task_id, label_id)

---

### project_activity_logs
- id
- project_id
- actor_user_id
- action
- metadata_json
- timestamps

Used for audit/debugging purposes.
