<?php
print "<head>";
print "<link rel=\"stylesheet\" href=\"./css/bootstrap.min.css\">";
print "<link rel=\"stylesheet\" href=\"./css/modern.css?v=20261123-3\">";
if (function_exists('csrf_token')) {
	print "<meta name=\"csrf-token\" content=\"" . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . "\">";
}
print "<script src=\"./js/jquery-3.3.1.min.js\"></script>";
print "<script src=\"./js/bootstrap.min.js\"></script>";
print "<script src=\"./js/gpon.js?v=20261123-1\"></script>";
print "<meta http-equiv=\"Content-Type\" content=\"text/html; charset=utf-8\"/>";
print "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">";
print "</head>";

?>