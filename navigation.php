<?php
$current_page = basename($_SERVER['PHP_SELF'], '.php');
$pon_pages = array('olt', 'pon', 'ip_pool', 'backup');
$profile_pages = array('line_profile', 'service_profile', 'services');
$tool_pages = array('graphs', 'logs', 'mac_trace');

function raisepon_nav_item_class($pages) {
    global $current_page;
    return in_array($current_page, (array) $pages, true) ? 'active' : '';
}
?>
<nav id="navbar1" class="navbar navbar-inverse navbar-fixed-top" aria-label="Main navigation">
    <div class="container-fluid rp-shell">
        <div class="navbar-header">
            <button type="button" class="navbar-toggle collapsed" data-toggle="collapse"
                    data-target="#raisepon-navigation" aria-expanded="false"
                    aria-controls="raisepon-navigation" aria-label="Toggle navigation">
                <span class="icon-bar"></span>
                <span class="icon-bar"></span>
                <span class="icon-bar"></span>
            </button>
            <a class="navbar-brand" href="index.php">Raisepon</a>
        </div>

        <?php if (isset($user_class) && (int) $user_class >= 1) { ?>
        <div id="raisepon-navigation" class="navbar-collapse collapse">
            <ul class="nav navbar-nav">
                <li class="<?php echo raisepon_nav_item_class('index'); ?>">
                    <a href="index.php">ONU Workbench</a>
                </li>
                <?php if ((int) $user_class >= 6) { ?>
                <li class="<?php echo raisepon_nav_item_class('customers'); ?>">
                    <a href="customers.php">Customers</a>
                </li>
                <li class="dropdown <?php echo raisepon_nav_item_class($pon_pages); ?>">
                    <a href="#" class="dropdown-toggle" data-toggle="dropdown" id="xpon"
                       role="button" aria-haspopup="true" aria-expanded="false">
                        Network <span class="caret"></span>
                    </a>
                    <ul class="dropdown-menu" aria-labelledby="xpon">
                        <li><a href="olt.php">OLTs</a></li>
                        <li><a href="pon.php">PON Ports</a></li>
                        <li><a href="ip_pool.php">IP Pools</a></li>
                        <li><a href="backup.php">Backups</a></li>
                    </ul>
                </li>
                <li class="dropdown <?php echo raisepon_nav_item_class($profile_pages); ?>">
                    <a href="#" class="dropdown-toggle" data-toggle="dropdown" id="profiles"
                       role="button" aria-haspopup="true" aria-expanded="false">
                        Provisioning <span class="caret"></span>
                    </a>
                    <ul class="dropdown-menu" aria-labelledby="profiles">
                        <li><a href="line_profile.php">Line Profiles</a></li>
                        <li><a href="service_profile.php">Service Profiles</a></li>
                        <li><a href="services.php">Services</a></li>
                    </ul>
                </li>
                <?php } ?>
                <li class="dropdown <?php echo raisepon_nav_item_class($tool_pages); ?>">
                    <a href="#" class="dropdown-toggle" data-toggle="dropdown" id="tools"
                       role="button" aria-haspopup="true" aria-expanded="false">
                        Monitoring <span class="caret"></span>
                    </a>
                    <ul class="dropdown-menu" aria-labelledby="tools">
                        <li><a href="graphs.php">Graphs</a></li>
                        <li><a href="logs.php">Logs</a></li>
                        <li><a href="mac_trace.php">MAC Trace</a></li>
                    </ul>
                </li>
                <?php if ((int) $user_class === 9) { ?>
                <li class="<?php echo raisepon_nav_item_class('accounts'); ?>">
                    <a href="accounts.php">Accounts</a>
                </li>
                <?php } ?>
            </ul>
            <a class="navbar-btn btn btn-default" href="logout.php">Sign out</a>
        </div>
        <?php } ?>
    </div>
</nav>
