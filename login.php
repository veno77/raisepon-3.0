<?php
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

include ("common.php");
include ("header.php");
include ("navigation.php");

if (!empty($_SESSION['id'])) {
	header('Location: index.php');
	exit;
}
?>
<body><center>
<h2>Login Here</h2>

<div class="container">
	<form action="login_submit.php" method="post">
		<input type="hidden" name="csrf_token" value="<?php echo raisepon_escape(csrf_token()); ?>">
		<div class="row">
			<div class="col-md-4"></div>
			<div class="col-md-4">
				<div class="form-group input-group">
					<span class="input-group-addon"><i class="glyphicon glyphicon-user"></i></span>
					<input type="text" id="username" name="username" class="form-control" placeholder="username" aria-describedby="sizing-addon1" value="" minlength="4" maxlength="20" size="30" autocomplete="username" required/>
				</div>
			</div>
			<div class="col-md-4"></div>
		</div>
		<div class="row">
			<div class="col-md-4"></div>
			<div class="col-md-4">
				<div class="form-group input-group">
					<span class="input-group-addon"><i class="glyphicon glyphicon-lock"></i></span>
					<input type="password" id="password" name="password" class="form-control" placeholder="password" aria-describedby="sizing-addon1" value="" maxlength="4096" autocomplete="current-password" required/>
				</div>
			</div>
			<div class="col-md-4"></div>
		</div>
		
			<div class="form-group">
				<button type="submit"  class="btn btn-default" value="Login">Login</button>
			</div>
	</form>
</div>
</body>
