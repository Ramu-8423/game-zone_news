<?php

$servername = "localhost";
$username = "u921379270_game_zone";
$password = "u921379270_Game_zone";
$dbname = "u921379270_game_zone";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>

