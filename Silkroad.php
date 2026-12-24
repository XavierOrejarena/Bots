<?php
$data = (file_get_contents("php://input"));
file_put_contents("sro.json", ($data));
?>
