<?php
declare(strict_types=1);

function page_how(): void
{
    layout_head(['page' => 'how', 'title' => 'How it works', 'canonical' => '/how-it-works', 'description' => 'From your first conversation to dependable care at home: a simple four-step process.']);
    ?>
<main id="main">
  <section class="page-hero">
    <div class="wrap page-hero-inner">
      <span class="eyebrow">Our process</span>
      <h1 class="display">Simple steps,<br><em>seamless care.</em></h1>
      <p class="lead">A straightforward path from your first consultation to personalized support at home.</p>
    </div>
  </section>

  <section class="section">
    <div class="wrap">
      <div class="step-grid step-grid-lg">
        <?= step_card(1, 'Start here', 'Start a conversation', 'Call or message our care team and tell us what support your loved one needs at home.') ?>
        <?= step_card(2, 'Understand', 'Complimentary assessment', 'We learn about routines, preferences, safety concerns and the schedule that works for your family.') ?>
        <?= step_card(3, 'Personalize', 'Create your care plan', 'A flexible plan is built around the right services, visit times and level of support, without unnecessary extras.') ?>
        <?= step_card(4, 'Begin care', 'Meet your caregiver', 'We thoughtfully match your family with a dependable caregiver and remain available as care needs evolve.') ?>
      </div>
    </div>
  </section>

  <section class="section process-band">
    <div class="wrap">
      <div class="section-head"><div><span class="eyebrow">Transparent guidance</span><h2>Designed around your family's comfort and schedule.</h2></div></div>
      <div class="why-grid three">
        <div class="why-card reveal"><?= ph('handshake') ?><h3>Zero hidden obligations</h3><p>Straightforward answers, transparent pricing and no pressure from our team.</p></div>
        <div class="why-card reveal"><?= ph('calendar-dots') ?><h3>Adaptive scheduling</h3><p>From a few hours of weekly companionship to continuous support, schedules adjust as needs shift.</p></div>
        <div class="why-card reveal"><?= ph('chat-circle-dots') ?><h3>Ongoing family updates</h3><p>Regular care check-ins and responsive communication, so you always know how things are going.</p></div>
      </div>
    </div>
  </section>

  <?= cta_band() ?>
</main>
<?php
    layout_foot();
}

function page_about(): void
{
    layout_head(['page' => 'about', 'title' => 'About us', 'canonical' => '/about', 'description' => 'A caregiver-owned East Bay home care team providing dignified, personalized non-medical care at home.']);
    ?>
<main id="main">
  <section class="page-hero">
    <div class="wrap page-hero-inner">
      <span class="eyebrow">About our team</span>
      <h1 class="display">Dedicated to care,<br><em>rooted in compassion.</em></h1>
      <p class="lead">The best place for healing, comfort and peace of mind is right at home.</p>
    </div>
  </section>

  <section class="section about-split">
    <div class="wrap about-grid">
      <figure class="about-figure reveal">
        <img src="<?= e(photo('companionship.jpg')) ?>" alt="A caregiver and client together at home">
        <div class="about-tag"><b>12+ years</b><span>Hands-on caregiving experience</span></div>
      </figure>
      <div class="about-copy">
        <span class="eyebrow">Our story and mission</span>
        <h2>Providing dignity, comfort and independence at home.</h2>
        <p>SOWI Home Care was built on a simple belief: aging or recovering in familiar surroundings brings unmatched peace of mind. We bridge the gap between professional care and personal warmth.</p>
        <p>Our team handpicks and trains compassionate caregivers who treat every client like family. From daily living assistance to specialized memory support, we tailor our approach to honor individual routines, preferences and dignity.</p>
        <div class="about-stats">
          <div><b>100%</b><span>Personalized care</span></div>
          <div><b>24/7</b><span>Support available</span></div>
          <div><b>Licensed</b><span>Background-checked</span></div>
        </div>
      </div>
    </div>
  </section>

  <section class="section values-band">
    <div class="wrap">
      <div class="section-head"><div><span class="eyebrow">Our core values</span><h2>The principles behind every act of care.</h2></div></div>
      <div class="why-grid three">
        <div class="why-card reveal"><?= ph('heart') ?><h3>Unconditional empathy</h3><p>Every person is treated with genuine warmth, deep respect and attentive emotional support.</p></div>
        <div class="why-card reveal"><?= ph('shield-check') ?><h3>Uncompromising safety</h3><p>Rigorous background checks and certified training keep the home secure and dependable.</p></div>
        <div class="why-card reveal"><?= ph('clock-clockwise') ?><h3>Reliable 24/7 presence</h3><p>Consistent, professional care and assistance are always available when you need them.</p></div>
      </div>
    </div>
  </section>

  <section class="section stat-band">
    <div class="wrap stat-row">
      <div><b>12+</b><span>Years of care</span></div>
      <div><b>2</b><span>East Bay counties</span></div>
      <div><b>HCO# 014700268</b><span>California licensed</span></div>
      <div><b>5.0</b><span>Google rating</span></div>
    </div>
  </section>

  <?= cta_band() ?>
</main>
<?php
    layout_foot();
}

function page_faqs(): void
{
    $faqs = [
        ['What types of home care services do you provide?', 'Personal care, bathing and dressing, light housekeeping, meal preparation, medication reminders, transportation, companionship, mobility support, senior home care, hospital-to-home assistance, 24-hour care and specialized dementia and Alzheimer\'s care.'],
        ['How is a personalized care plan created?', 'The process begins with a conversation about routines, preferences, health considerations and support needs. From there, a flexible care plan is developed and adjusted as those needs change.'],
        ['Can care be scheduled for a few hours or around the clock?', 'Yes. Care can be arranged around individual needs, from scheduled assistance and companionship to continuous 24-hour home care. Availability and the recommended schedule are confirmed during the care consultation.'],
        ['Do you provide dementia and Alzheimer\'s care at home?', 'Yes. Specialized in-home support is available for individuals living with dementia or Alzheimer\'s, focused on familiar routines, reassurance, safety and compassionate person-centred assistance.'],
        ['How do you match a caregiver with a client?', 'Matching considers care needs, personality, preferences, schedule and household routine. The goal is a comfortable relationship built on consistency, trust and respectful communication.'],
        ['Which communities are included in your service area?', 'Home care is available throughout Alameda and Contra Costa counties, including Emeryville, Oakland, Berkeley, Alameda, Hayward, Richmond, Concord, Walnut Creek and surrounding East Bay areas.'],
        ['How quickly can home care services begin?', 'Start times depend on the type of care, required schedule, location and caregiver availability. Contact the care team to discuss the situation and plan the next steps.'],
        ['Are your caregivers insured, bonded and background-checked?', 'Yes. Every caregiver undergoes rigorous background screening, reference checks and professional training, and is fully bonded and insured.'],
        ['What happens if our regular caregiver is sick or unavailable?', 'We maintain a reliable network of professional back-up caregivers. A fully briefed substitute is arranged to keep care uninterrupted.'],
        ['Can we change or cancel the care schedule if needs evolve?', 'Yes. Care plans are flexible. As needs change, we work with your family to scale hours or modify services with straightforward notice.'],
        ['Is there a deposit, and how does payment work?', 'Care begins with a 25% deposit on the first invoice, paid securely by card. The balance is billed after care begins, with itemized invoices and sales tax shown where it applies.'],
        ['Are home care services taxed in California?', 'Non-medical home care services are exempt from California sales tax. Sales tax applies only to taxable goods such as a safety or supplies kit.'],
    ];
    layout_head(['page' => 'faqs', 'title' => 'FAQs', 'canonical' => '/faqs', 'description' => 'Answers to the questions families most often ask about in-home care.']);
    ?>
<main id="main">
  <section class="page-hero">
    <div class="wrap page-hero-inner">
      <span class="eyebrow">Frequently asked questions</span>
      <h1 class="display">Clear answers,<br><em>confident care.</em></h1>
      <p class="lead">Everything you need to know about our home care services.</p>
    </div>
  </section>
  <section class="section">
    <div class="wrap faq-wrap">
      <div class="faq-list">
        <?php foreach ($faqs as $i => [$q, $a]) { echo faq_item($q, '<p>' . e($a) . '</p>', 0); } ?>
      </div>
      <aside class="faq-aside">
        <div class="quote-card">
          <span class="eyebrow">Still have questions?</span>
          <h3>Talk with our care team.</h3>
          <p>No pressure, no obligation.</p>
          <a class="btn btn-block" href="<?= e(tel_link()) ?>"><?= ph('phone') ?> <?= e(pretty_phone()) ?></a>
          <a class="link-arrow center" href="<?= e(url('/contact')) ?>">Send a message <?= ph('arrow-right') ?></a>
        </div>
      </aside>
    </div>
  </section>
  <?= cta_band() ?>
</main>
<?php
    layout_foot();
}
