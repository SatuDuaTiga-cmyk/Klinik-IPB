<?php
$host     = "localhost";
$port     = "5432";
$dbname   = "postgres";
$user     = "postgres";
$password = "abi100100"; 

$conn = pg_connect("host=$host port=$port dbname=$dbname user=$user password=$password");

if (!$conn) {
    die("Koneksi ke PostgreSQL gagal: " . pg_last_error());
}

pg_query($conn, "SET search_path TO klinik_ipb");
?>