<?php

session_start();
header('Content-Type: application/json');
require_once 'config.php';

function resp(array $data): void {
    echo json_encode($data);
    exit;
}


function err(string $msg, int $code = 400): void {
    http_response_code($code);
    resp(['error' => $msg]);
}

function requireLogin(): void {
    if (empty($_SESSION['uid'])) err('Not logged in. Please sign in.', 401);
}


function body(): array {
    return json_decode(file_get_contents('php://input'), true) ?? [];
}


function esc(string $v): string {
    global $conn;
    return $conn->real_escape_string($v);
}


function getUser(int $id): ?array {
    global $conn;
    $r = $conn->query("SELECT id,name,email,role,created,addr,gender,pic FROM users WHERE id=$id LIMIT 1");
    if (!$r || $r->num_rows === 0) return null;
    return $r->fetch_assoc();
}



$action = $_GET['a'] ?? '';

switch ($action) {



    case 'login': {
        $d = body();
        $email = esc(trim($d['email'] ?? ''));
        if (!$email) err('Email is required.');

        $r = $conn->query("SELECT * FROM users WHERE email='$email' LIMIT 1");
        if (!$r || $r->num_rows === 0) err('Invalid email or password.');

        $u = $r->fetch_assoc();
        if (!password_verify($d['pass'] ?? '', $u['pass'])) err('Invalid email or password.');

        $_SESSION['uid'] = (int) $u['id'];
        unset($u['pass']);
        resp(['user' => $u]);
    }

    case 'register': {
        $d    = body();
        $name = trim($d['name'] ?? '');
        $email= trim($d['email'] ?? '');
        $pass = $d['pass'] ?? '';

        if (!$name)           err('Full name is required.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) err('Enter a valid email address.');
        if (strlen($pass) < 6) err('Password must be at least 6 characters.');

        $sName  = esc($name);
        $sEmail = esc($email);
        $hash   = password_hash($pass, PASSWORD_DEFAULT);
        $today  = date('Y-m-d');

        $ok = $conn->query(
            "INSERT INTO users (name,email,pass,role,created,addr,gender)
             VALUES ('$sName','$sEmail','$hash','User','$today','','')"
        );

        if (!$ok) err('That email is already registered.');
        resp(['ok' => true]);
    }

    case 'logout': {
        session_destroy();
        resp(['ok' => true]);
    }

   

    case 'me': {
        if (empty($_SESSION['uid'])) { resp(['user' => null]); }
        $u = getUser((int) $_SESSION['uid']);
        if (!$u) { session_destroy(); resp(['user' => null]); }
        resp(['user' => $u]);
    }



    case 'notes': {
        requireLogin();
        $uid = (int) $_SESSION['uid'];
        $r   = $conn->query(
            "SELECT * FROM notes WHERE uid=$uid ORDER BY date DESC"
        );
        $notes = [];
        while ($row = $r->fetch_assoc()) $notes[] = $row;
        resp(['notes' => $notes]);
    }

    case 'save_note': {
        requireLogin();
        $d   = body();
        $uid = (int) $_SESSION['uid'];

        $title = esc(trim($d['title'] ?? ''));
        $body2 = esc(trim($d['body']  ?? ''));
        $cat   = esc($d['cat'] ?? 'Personal');
        $clr   = esc($d['clr'] ?? 'cb');

        if (!$title) err('Title is required.');
        if (!$body2) err('Content is required.');

        if (!empty($d['id'])) {
          
            $id = (int) $d['id'];
            $conn->query(
                "UPDATE notes SET title='$title',body='$body2',cat='$cat',clr='$clr'
                 WHERE id=$id AND uid=$uid"
            );
        } else {
        
            $dt = date('Y-m-d H:i:s');
            $conn->query(
                "INSERT INTO notes (uid,title,body,cat,clr,date)
                 VALUES ($uid,'$title','$body2','$cat','$clr','$dt')"
            );
            $d['id'] = $conn->insert_id;
        }

      
        $id  = (int) $d['id'];
        $row = $conn->query("SELECT * FROM notes WHERE id=$id LIMIT 1")->fetch_assoc();
        resp(['note' => $row]);
    }

    case 'delete_note': {
        requireLogin();
        $d   = body();
        $id  = (int) ($d['id'] ?? 0);
        $uid = (int) $_SESSION['uid'];
        if (!$id) err('Note id required.');
        $conn->query("DELETE FROM notes WHERE id=$id AND uid=$uid");
        resp(['ok' => true]);
    }


    case 'users': {
        requireLogin();
        $r     = $conn->query(
            "SELECT id,name,email,role,created,addr,gender,pic FROM users ORDER BY created DESC"
        );
        $users = [];
        while ($row = $r->fetch_assoc()) $users[] = $row;
        resp(['users' => $users]);
    }

    case 'save_user': {
        requireLogin();
        $d    = body();
        $name = esc(trim($d['name']  ?? ''));
        $email= esc(trim($d['email'] ?? ''));
        $pass = $d['pass'] ?? '';
        $role = ($d['role'] === 'Admin') ? 'Admin' : 'User';

        if (!$name || !$email) err('Name and email are required.');

        if (!empty($d['id'])) {
            // UPDATE
            $id      = (int) $d['id'];
            $passSQL = $pass ? ",pass='" . esc(password_hash($pass, PASSWORD_DEFAULT)) . "'" : '';
            $conn->query(
                "UPDATE users SET name='$name',email='$email',role='$role'$passSQL WHERE id=$id"
            );
            resp(['ok' => true]);
        } else {
      
            if (!$pass) err('Password is required for new users.');
            $hash  = password_hash($pass, PASSWORD_DEFAULT);
            $today = date('Y-m-d');
            $ok    = $conn->query(
                "INSERT INTO users (name,email,pass,role,created,addr,gender)
                 VALUES ('$name','$email','$hash','$role','$today','','')"
            );
            if (!$ok) err('That email is already registered.');
            resp(['ok' => true, 'id' => $conn->insert_id]);
        }
    }

    case 'delete_user': {
        requireLogin();
        $d   = body();
        $id  = (int) ($d['id'] ?? 0);
        $uid = (int) $_SESSION['uid'];
        if (!$id)       err('User id required.');
        if ($id === $uid) err("You can't delete your own account.");
        $conn->query("DELETE FROM users WHERE id=$id");
        resp(['ok' => true]);
    }



    case 'save_profile': {
        requireLogin();
        $d      = body();
        $uid    = (int) $_SESSION['uid'];
        $name   = esc(trim($d['name']   ?? ''));
        $email  = esc(trim($d['email']  ?? ''));
        $addr   = esc($d['addr']   ?? '');
        $gender = esc($d['gender'] ?? '');
        $pass   = $d['pass'] ?? '';

        if (!$name || !$email) err('Name and email are required.');

        $passSQL = $pass ? ",pass='" . esc(password_hash($pass, PASSWORD_DEFAULT)) . "'" : '';

        // Only update pic column if a new pic was actually sent in the request
        if (array_key_exists('pic', $d)) {
            $pic    = esc($d['pic'] ?? '');
            $conn->query(
                "UPDATE users SET name='$name',email='$email',addr='$addr',
                 gender='$gender',pic='$pic'$passSQL WHERE id=$uid"
            );
        } else {
            $conn->query(
                "UPDATE users SET name='$name',email='$email',
                 addr='$addr',gender='$gender'$passSQL WHERE id=$uid"
            );
        }

        $u = getUser($uid);
        resp(['user' => $u]);
    }

 

    default:
        err("Unknown action: '$action'");
}