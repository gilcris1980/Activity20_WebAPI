<?php
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Factory\AppFactory;

require __DIR__ . '/vendor/autoload.php';

$app = AppFactory::create();

// IMPORTANTE: Siguraduhin na ang folder name mo sa htdocs ay 'activity20'
$app->setBasePath('/activity20');

// Middlewares para sa JSON at routing
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();
$app->addErrorMiddleware(true, true, true);

// Database connection helper
function getDB() {
    $dbhost = "localhost";
    $dbuser = "root";
    $dbpass = "";
    $dbname = "snack_db";
    return new PDO("mysql:host=$dbhost;dbname=$dbname", $dbuser, $dbpass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
}

// --- AUTH ROUTES ---

// POST /api/register - Para sa User Registration
$app->post('/api/register', function (Request $request, Response $response) {
    $data = $request->getParsedBody();
    
    if (empty($data['username']) || empty($data['password'])) {
        $response->getBody()->write(json_encode(["error" => "Missing username or password"]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    try {
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
        $stmt->execute([$data['username'], password_hash($data['password'], PASSWORD_DEFAULT)]);
        
        $response->getBody()->write(json_encode(["status" => "User Registered"]));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (PDOException $e) {
        $response->getBody()->write(json_encode(["error" => "Registration failed: " . $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
});

// POST /api/login - Para sa User Login
$app->post('/api/login', function (Request $request, Response $response) {
    $data = $request->getParsedBody();
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$data['username']]);
    $user = $stmt->fetch();

    if ($user && password_verify($data['password'], $user['password'])) {
        $token = bin2hex(random_bytes(16));
        $db->prepare("UPDATE users SET token = ? WHERE id = ?")->execute([$token, $user['id']]);
        $response->getBody()->write(json_encode(["token" => $token, "message" => "Login Successful"]));
    } else {
        $response->getBody()->write(json_encode(["error" => "Invalid credentials"]));
        return $response->withStatus(401);
    }
    return $response->withHeader('Content-Type', 'application/json');
});

// --- SNACK ROUTES ---

// GET All Snacks - Ipakita ang lahat ng snacks
$app->get('/api/snack', function (Request $request, Response $response) {
    try {
        $db = getDB();
        $data = $db->query("SELECT * FROM snacks")->fetchAll();
        $response->getBody()->write(json_encode($data));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (PDOException $e) {
        $response->getBody()->write(json_encode(["error" => "Database error: " . $e->getMessage()]));
        return $response->withStatus(500);
    }
});

// POST Add Snack - Mag-dagdag ng bagong snack
$app->post('/api/snack', function (Request $request, Response $response) {
    $data = $request->getParsedBody();
    
    if (empty($data['name']) || empty($data['price'])) {
        $response->getBody()->write(json_encode(["error" => "Missing snack name or price"]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    try {
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO snacks (name, price) VALUES (?, ?)");
        $stmt->execute([$data['name'], $data['price']]);
        
        $response->getBody()->write(json_encode(["message" => "Snack added successfully"]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(201);
    } catch (PDOException $e) {
        $response->getBody()->write(json_encode(["error" => "Failed to add snack: " . $e->getMessage()]));
        return $response->withStatus(500);
    }
});

// PUT Update Snack - BAGONG ADDED: Para ma-fix ang Method Not Allowed
$app->put('/api/snack', function (Request $request, Response $response) {
    $data = $request->getParsedBody();
    
    if (empty($data['id']) || empty($data['name']) || empty($data['price'])) {
        $response->getBody()->write(json_encode(["error" => "ID, name, and price are required"]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    try {
        $db = getDB();
        $stmt = $db->prepare("UPDATE snacks SET name = ?, price = ? WHERE id = ?");
        $stmt->execute([$data['name'], $data['price'], $data['id']]);
        
        $response->getBody()->write(json_encode(["message" => "Snack updated"]));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (PDOException $e) {
        $response->getBody()->write(json_encode(["error" => "Update failed: " . $e->getMessage()]));
        return $response->withStatus(500);
    }
});

// DELETE Snack - Para mag-delete ng record
$app->delete('/api/snack', function (Request $request, Response $response) {
    $data = $request->getParsedBody();
    if (empty($data['id'])) {
        $response->getBody()->write(json_encode(["error" => "ID is required"]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }   
    try {
        $db = getDB();
        $stmt = $db->prepare("DELETE FROM snacks WHERE id = ?");
        $stmt->execute([$data['id']]);
        $response->getBody()->write(json_encode(["message" => "Snack deleted"]));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (PDOException $e) {
        $response->getBody()->write(json_encode(["error" => "Delete failed: " . $e->getMessage()]));
        return $response->withStatus(500);
    }
});

$app->run();