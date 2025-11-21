# PHP Social Media Platform 🚀

A full-stack social media web application built with **PHP, MySQL, Bootstrap, jQuery, and PHPMailer**.  
This project includes both a **User Interface** and a **complete Admin Dashboard**, featuring posts, likes, comments, followers, messaging, and real-time notifications.

---

## 📌 Features

### 👤 User Features
- User registration & login  
- Google Login (OAuth) supported  
- Edit profile (bio, name, picture)  
- Create posts (text + media uploads)  
- Like / Unlike posts  
- Comment on posts  
- Follow / Unfollow users  
- Messaging (Direct Messages)  
- Notification system  
- Profile page with user info  
- Privacy settings, language options, logout timer  
- Responsive UI with Bootstrap  

---

### 🛠 Admin Dashboard Features
- Admin Login (with roles: superadmin, editor, viewer)  
- Manage users (view, edit, block, suspend)  
- Manage posts & comments  
- View feedback submitted by users  
- Admin profile system  
- Media management  
- Secure access control  
- Real-time data display  
- Clean and modern dashboard design  

---

## 💾 Database Structure

✔ Fully relational database with foreign keys  
✔ Includes tables for:  
- users  
- user_profiles  
- followers  
- posts  
- post_likes  
- post_comments  
- messages  
- notifications  
- admins  
- admin_profiles  
- feedback  
- settings  

📂 **Import `database.sql`** (included in this project) using phpMyAdmin.

---

## 🧰 Tech Stack

| Technology | Purpose |
|-----------|---------|
| **PHP (8.x)** | Backend logic & routing |
| **MySQL (MariaDB)** | Database |
| **Bootstrap 5** | UI & layouts |
| **jQuery** | Dynamic actions & AJAX |
| **PHPMailer** | Email/OTP, notifications |
| **HTML/CSS/JS** | Frontend |

---

## 🚀 How to Run This Project

### **1. Install Requirements**
- XAMPP / WAMP / LAMP  
- PHP 8+  
- MySQL / MariaDB  

### **2. Setup Project**
1. Download or clone this repository  
2. Place folder in:  
3. Start **Apache** and **MySQL** from XAMPP  
4. Open phpMyAdmin → Import `database.sql`  
5. Configure database in:
$conn = mysqli_connect("localhost", "root", "", "dishank_project");
6. http://localhost/your-folder/

