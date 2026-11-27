
<?php
// MKU Embu ICT Support System
// Main application entry point

$app_name = "MKU Embu ICT Support";
$institution = "Mount Kenya University";
$centre = "Embu Centre";

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?php echo $app_name; ?></title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <header class="main-header">
        <div class="container header-content">

            <div class="brand">
                <h2>MKU <span>ICT SUPPORT</span></h2>
                <small><?php echo $centre; ?></small>
            </div>

            <nav>
                <a href="index.php">Home</a>
                <a href="#support">Get Support</a>
                <a href="#track">Track Ticket</a>
                <a href="student/register.php">Student Registration</a>
                <a href="student/login.php">Student Login</a>
                <a href="auth/login.php" class="login-btn">Login</a>
            </nav>

        </div>
    </header>

    <section class="hero">

        <div class="container hero-content">

            <span class="welcome-tag">MKU EMBU CENTRE ICT HELP DESK</span>

            <h1>How can we help you today?</h1>

            <p>
                Experiencing an ICT problem? We are here to help.
                Submit a support request and let our ICT team
                assist you.
            </p>

            <div class="hero-buttons">
                <a href="student/submit_ticket.php" class="primary-btn">
                    Submit a Ticket
                </a>
              

                <a href="student/track_ticket.php" class="secondary-btn">
                    Track Existing Ticket
                </a>

                
            
            </div>

        </div>

    </section>

    <section class="support-section" id="support">

        <div class="container">

            <h2>What do you need help with?</h2>

            <p class="section-description">
                Select a category to get the right ICT support.
            </p>

            <div class="support-grid">

                <div class="support-card">
                    <h3>Internet & Wi-Fi</h3>
                    <p>Connectivity and network problems.</p>
                </div>

                <div class="support-card">
                    <h3>Student Portal</h3>
                    <p>Portal login and access problems.</p>
                </div>

                <div class="support-card">
                    <h3>E-Learning / LMS</h3>
                    <p>Online learning and assessment issues.</p>
                </div>

                <div class="support-card">
                    <h3>Student Email</h3>
                    <p>Email access and configuration.</p>
                </div>

                <div class="support-card">
                    <h3>Computer Support</h3>
                    <p>Hardware and software problems.</p>
                </div>

                <div class="support-card">
                    <h3>Other ICT Issues</h3>
                    <p>Any other ICT-related assistance.</p>
                </div>

            </div>

        </div>

    </section>

    <section class="track-section" id="track">

        <div class="container">

            <h2>Track Your Support Request</h2>

            <p>
                Already submitted a ticket? You will be able
                to check its progress using your ticket number.
            </p>

            <form action="#" method="POST" class="track-form">

                <input
                    type="text"
                    name="ticket_number"
                    placeholder="Enter your ticket number"
                    required
                >

                <button type="submit">Track Ticket</button>

            </form>

        </div>

    </section>

    <footer>
        <p>
            &copy; <?php echo date("Y"); ?>
            <?php echo $institution; ?> - <?php echo $centre; ?>.
            ICT Support System.
        </p>
    </footer>

</body>
</html>
