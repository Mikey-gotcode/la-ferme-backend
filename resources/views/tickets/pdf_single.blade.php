{{-- resources/views/tickets/pdf_single.blade.php --}}
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>Ticket - {{ $ticket->ticket_code ?? $ticket->ticket_number ?? $ticket->id }}</title>
  <style>
    /* ----------------------------------------------------------------------
     * 1. FONTS & COLOR PALETTE
     * ---------------------------------------------------------------------- */
    @font-face {
        font-family: 'Bebas Neue';
        /* Use base64 data URI for reliable Dompdf font loading */
        src: url("data:application/x-font-ttf;charset=utf-8;base64,{{ $pdfAssets['bebasNeueFont'] }}") format('truetype');
        font-weight: 400;
        font-style: normal;
    }

    body {
        font-family: 'Arial', sans-serif;
        margin: 0;
        padding: 0;
        background-color: #2c0e0b; /* Dark red/brown background */
        color: #fff;
    }

    .color-primary { color: #a4261d; } /* Main Ticket Red */
    .color-accent { color: #fce311; } /* Yellow Accent */
    .color-dark { color: #5a1811; }  /* Deep Red Border */

    /* ----------------------------------------------------------------------
     * 2. TICKET STRUCTURE & LAYOUT
     * ---------------------------------------------------------------------- */

    .page-wrapper {
        width: 700px; /* Fixed width for A4 compatibility, ~180mm */
        margin: 40px auto;
        padding: 0;
    }

    .ticket-container {
        position: relative;
        background-color: #a4261d; /* Main Ticket Red */
        border: 8px solid #5a1811; /* Dark Red Outer Frame */
        border-radius: 12px;
        /* Remove overflow: hidden here so images can slightly touch the border */
        box-shadow: 0 10px 20px rgba(0, 0, 0, 0.3);
    }

    /* New Inner Content Container to restrict absolute children */
    .inner-content-boundary {
        position: relative;
        width: 100%;
        height: 100%;
        overflow: hidden; /* CRUCIAL FIX: Keeps absolute images inside this boundary */
    }

    /* Main Content Area */
    .ticket-main {
        padding: 40px;
        padding-bottom: 20px; /* Reduced bottom padding */
        position: relative;
        z-index: 20; /* Ensure content is on top of background images */
    }

    /* Visual Tear/Perforation Line */
    .tear-line {
        position: relative;
        height: 40px;
        margin: 0;
        background-color: #7b1e16; /* Slightly darker inner section */
        /* Dashed Line SVG Border for separation */
        border-top: 2px dashed #fce311;
        border-bottom: 2px dashed #fce311;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.9rem;
        text-transform: uppercase;
        letter-spacing: 2px;
        font-weight: bold;
        z-index: 10;
        color: #fff; /* Ensure text is visible */
    }

    /* Terms and QR Section */
    .ticket-bottom {
        display: flex;
        padding: 40px;
        background-color: #7b1e16; /* Slightly darker inner section */
    }

    /* ----------------------------------------------------------------------
     * 3. TYPOGRAPHY & DATA
     * ---------------------------------------------------------------------- */

    .header-text h2 {
        font-size: 1.1rem;
        font-weight: normal;
        margin: 0 0 5px 0;
        text-transform: uppercase;
    }
    .header-text h1 {
        font-family: 'Bebas Neue', sans-serif;
        font-size: 5rem; /* Larger and punchier */
        line-height: 1;
        margin: 0;
        padding-right: 180px; /* PUSHES CONTENT AWAY FROM RIGHT SIDE METADATA */
    }
    .ticket-meta {
        text-align: right;
        width: 200px; /* Fixed width for right column content */
        flex-shrink: 0;
    }
    .ticket-id {
        font-size: 1.2rem; /* Adjusted size */
        font-weight: bold;
        margin: 10px 0 0 0;

    }
    .event-time {
        font-size: 2.5rem;
        font-family: 'Bebas Neue', sans-serif;
        color: #fce311;
        margin: 0;
        line-height: 1;
    }
    .event-date {
        font-size: 1.5rem;
        font-weight: normal;
        margin: 5px 0 0 0;
    }
    .event-location {
        font-size: 1.2rem;
        font-weight: bold;
        color: #fce311;
        margin-top: 15px;
    }

    /* Terms Section Styling */
    .terms-section h3 {
        font-family: 'Bebas Neue', sans-serif;
        font-size: 2.5rem;
        margin: 0 0 15px 0;
    }
    .terms-list {
        list-style-type: disc;
        padding-left: 20px;
        font-size: 0.9rem;
        line-height: 1.4;
    }
    .terms-list li {
        margin-bottom: 5px;
        padding-left: 5px;
    }

    /* ----------------------------------------------------------------------
     * 4. IMAGES AND QR CODE (ABSOLUTE/Z-INDEX LAYERING)
     * ---------------------------------------------------------------------- */

    /* Container for all absolute/layered images */
    .image-layer-container {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        z-index: 10; /* Below content but above background */
        opacity: 0.7; /* Subtler background effect */
    }

    .layered-image {
        position: absolute;
        height: auto;
        opacity: 0.8;
    }

    /* Specific Placement using Z-Index and Positioning */
    .img-chicken {
        width: 150px;
        top: -30px; /* Moved up to be in the frame */
        right: 10%;
        transform: rotate(15deg);
        z-index: 12;
    }

    .img-ribs {
        width: 120px;
        top: 55%; /* Adjusted placement */
        left: -10px; /* Adjusted placement */
        transform: rotate(-5deg);
        z-index: 11;
    }

    .img-onion {
        width: 100px;
        top: 15%;
        right: 0; /* Moved to edge */
        transform: rotate(-10deg);
        z-index: 11;
    }

    .img-wedges {
        width: 130px;
        bottom: 25%; /* Adjusted placement */
        right: 15%;
        transform: rotate(5deg);
        z-index: 12;
    }

    /* QR Code */
    .qr-code-section {
        width: 180px; /* Fixed width for QR container */
        flex-shrink: 0;
        text-align: center;
        margin-right: 30px;
    }
    .qr-code-section img {
        width: 150px;
        height: 150px;
        border: 8px solid #a4261d;
        background: #fff;
        padding: 5px;
        border-radius: 8px;
        box-shadow: 0 0 10px rgba(0, 0, 0, 0.5);
    }
    .qr-code-label {
        margin-top: 10px;
        font-size: 0.8rem;
        font-weight: bold;
        text-transform: uppercase;
        color: #fce311;
    }
  </style>
</head>
<body>
  <div class="page-wrapper">
    <div class="ticket-container">

      <div class="inner-content-boundary">
          {{-- ABSOLUTE LAYERED IMAGES (Now contained within inner-content-boundary) --}}
          <div class="image-layer-container">
            <img class="layered-image img-chicken"
                src="data:image/png;base64,{{ $pdfAssets['chickenImage'] }}"
                alt="Grilled Chicken" />
            <img class="layered-image img-ribs"
                src="data:image/png;base64,{{ $pdfAssets['ribsImage'] }}"
                alt="Ribs" />
            <img class="layered-image img-onion"
                src="data:image/png;base64,{{ $pdfAssets['onionRingsImage'] }}"
                alt="Onion Rings" />
            <img class="layered-image img-wedges"
                src="data:image/png;base64,{{ $pdfAssets['wedgesImage'] }}"
                alt="Potato Wedges" />
          </div>

          {{-- TICKET MAIN CONTENT (Above Images) --}}
          <div class="ticket-main">
            <div style="display: flex; justify-content: space-between; align-items: flex-start;">
              <div class="header-text" style="flex-grow: 1;">
                <h2>Let's get grillin' and chillin' at the...</h2>
                <h1>NAIKULA<br>BBQ COOKOUT</h1>
                <p class="event-location">DAIVIN AUTOCENTRE - KITCHEN 533</p>
              </div>

              <div class="ticket-meta">
                <p class="event-time">12PM - 10PM</p>
                <p class="event-date">13th December 2025</p>
                <p class="ticket-id">TICKET ID: {{ $ticket->ticket_code ?? $ticket->ticket_number ?? $ticket->id }}</p>
              </div>
            </div>
          </div>

          {{-- PERFORATION LINE --}}
          <div class="tear-line">
            --- TEAR ALONG DOTTED LINE FOR ENTRY ---
          </div>

          {{-- TICKET BOTTOM SECTION (QR & TERMS) --}}
          <div class="ticket-bottom">

            <div class="qr-code-section">
                {{-- QR Code Placeholder/Image --}}
                @if(!empty($qrDataUri))
                  <img src="{{ $qrDataUri }}" alt="QR code" />
                @elseif(!empty($qrInline))
                  {!! $qrInline !!}
                @else
                  <div style="width:150px;height:150px;background:#fff;display:flex;align-items:center;justify-content:center;">NO QR</div>
                @endif
                <p class="qr-code-label">Scan to validate entry</p>
            </div>

            <div class="terms-section" style="flex-grow: 1;">
              <h3>Ticket Terms</h3>
              <ul class="terms-list">
                <li>This ticket is non-transferable and can only be used by the individual named on the ticket.</li>
                <li>Tickets are non-refundable.</li>
                <li>Please carry a valid ID with your ticket for age verification.</li>
                <li>The event organizers reserve the right to refuse entry or remove individuals from the event for inappropriate behavior.</li>
                <li>All event attendees agree to abide by the event's safety and conduct rules.</li>
              </ul>
            </div>
          </div>
      </div>
    </div>
  </div>
</body>
</html>
