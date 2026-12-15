<?php
/**
 * contact.php — Contact & Support page
 * Stores messages in contact_messages table securely.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$page_title = 'Contact Us';
$page_description = 'Have questions or feedback? Get in touch with the RideShare team.';

$errors = [];
$success_msg = '';

$name    = '';
$email   = '';
$subject = '';
$message = '';

if (is_logged_in()) {
    $name  = $_SESSION['user_name'] ?? '';
    $email = $_SESSION['user_email'] ?? '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (empty($name)) {
        $errors['name'] = 'Please enter your full name.';
    } elseif (mb_strlen($name) > 120) {
        $errors['name'] = 'Name cannot exceed 120 characters.';
    }

    if (empty($email)) {
        $errors['email'] = 'Please provide an email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please provide a valid email address.';
    }

    if (empty($message)) {
        $errors['message'] = 'Please enter your message.';
    } elseif (mb_strlen($message) < 10) {
        $errors['message'] = 'Message must be at least 10 characters long.';
    }

    if (empty($errors)) {
        try {
            $pdo = db();
            $stmt = $pdo->prepare("
                INSERT INTO contact_messages (name, email, subject, message, created_at)
                VALUES (:name, :email, :subject, :message, NOW())
            ");
            $stmt->execute([
                ':name'    => $name,
                ':email'   => $email,
                ':subject' => $subject ?: 'General Inquiry',
                ':message' => $message,
            ]);

            $success_msg = 'Thank you for reaching out! Your message has been received. Our team will review it shortly.';
            // Clear message form fields on success
            $subject = '';
            $message = '';
        } catch (PDOException $e) {
            $errors['general'] = 'An unexpected error occurred while saving your message. Please try again later.';
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="py-12 bg-gray-50 min-h-screen">
  <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="text-center mb-10">
      <h1 class="text-3xl font-extrabold text-gray-900 tracking-tight sm:text-4xl">
        Get in Touch
      </h1>
      <p class="mt-3 text-lg text-gray-600">
        Have questions about booking a ride, offering a trip, or platform policies? We are here to help.
      </p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
      <!-- Contact Info Card -->
      <div class="bg-blue-600 text-white rounded-2xl p-8 flex flex-col justify-between shadow-sm">
        <div>
          <h2 class="text-xl font-bold mb-4">Contact Information</h2>
          <p class="text-blue-100 text-sm leading-relaxed mb-6">
            Fill out the form and our support team will get back to you as soon as possible.
          </p>

          <div class="space-y-4 text-sm">
            <div class="flex items-start gap-3">
              <svg class="w-5 h-5 text-blue-200 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
              </svg>
              <span>support@rideshare.local</span>
            </div>
            <div class="flex items-start gap-3">
              <svg class="w-5 h-5 text-blue-200 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
              </svg>
              <span>Mon - Fri: 9:00 AM – 6:00 PM</span>
            </div>
          </div>
        </div>

        <div class="mt-8 pt-6 border-t border-blue-500/50 text-xs text-blue-200">
          <p>Local Car Pooling System prototype</p>
        </div>
      </div>

      <!-- Contact Form -->
      <div class="md:col-span-2 bg-white rounded-2xl p-8 border border-gray-200 shadow-sm">
        <?php if (!empty($success_msg)): ?>
          <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 text-green-800 flex items-start gap-3">
            <svg class="w-5 h-5 text-green-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
            </svg>
            <div>
              <p class="font-semibold text-sm">Success</p>
              <p class="text-sm mt-0.5"><?= e($success_msg) ?></p>
            </div>
          </div>
        <?php endif; ?>

        <?php if (isset($errors['general'])): ?>
          <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm">
            <?= e($errors['general']) ?>
          </div>
        <?php endif; ?>

        <form action="/contact.php" method="POST" novalidate class="space-y-5">
          <?= csrf_field() ?>

          <div>
            <label for="name" class="block text-sm font-medium text-gray-700 mb-1">Your Name *</label>
            <input type="text" id="name" name="name" value="<?= e($name) ?>"
                   class="w-full px-4 py-2.5 rounded-xl border <?= isset($errors['name']) ? 'border-red-400 focus:ring-red-500' : 'border-gray-300 focus:ring-blue-500' ?> focus:outline-none focus:ring-2 text-sm text-gray-900"
                   required>
            <?php if (isset($errors['name'])): ?>
              <p class="mt-1 text-xs text-red-600"><?= e($errors['name']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Your Email *</label>
            <input type="email" id="email" name="email" value="<?= e($email) ?>"
                   class="w-full px-4 py-2.5 rounded-xl border <?= isset($errors['email']) ? 'border-red-400 focus:ring-red-500' : 'border-gray-300 focus:ring-blue-500' ?> focus:outline-none focus:ring-2 text-sm text-gray-900"
                   required>
            <?php if (isset($errors['email'])): ?>
              <p class="mt-1 text-xs text-red-600"><?= e($errors['email']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label for="subject" class="block text-sm font-medium text-gray-700 mb-1">Subject (Optional)</label>
            <input type="text" id="subject" name="subject" value="<?= e($subject) ?>" placeholder="e.g., Question about offering a ride"
                   class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-blue-500 focus:outline-none focus:ring-2 text-sm text-gray-900">
          </div>

          <div>
            <label for="message" class="block text-sm font-medium text-gray-700 mb-1">Message *</label>
            <textarea id="message" name="message" rows="5"
                      class="w-full px-4 py-2.5 rounded-xl border <?= isset($errors['message']) ? 'border-red-400 focus:ring-red-500' : 'border-gray-300 focus:ring-blue-500' ?> focus:outline-none focus:ring-2 text-sm text-gray-900"
                      placeholder="How can we assist you?" required><?= e($message) ?></textarea>
            <?php if (isset($errors['message'])): ?>
              <p class="mt-1 text-xs text-red-600"><?= e($errors['message']) ?></p>
            <?php endif; ?>
          </div>

          <button type="submit" class="w-full py-3 px-6 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 transition-colors shadow">
            Send Message
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
