<?php
/**
 * Template: Wealth Market archive
 *
 * Renders the featured offer + standard grid using data synced from the
 * Lifetechverse API. Adapted from the supplied design mockup.
 *
 * @package Lifetechverse_Sync
 */

defined( 'ABSPATH' ) || exit;

// ─── Helper closures ──────────────────────────────────────────────────────────
$get_field_value = function( $key, $post_id ) {
    if ( function_exists( 'get_field' ) ) {
        $val = get_field( $key, $post_id );
        if ( null !== $val && '' !== $val && false !== $val ) {
            return $val;
        }
    }
    $meta = get_post_meta( $post_id, $key, true );
    return $meta;
};

$format_money = function( $amount ) {
    if ( '' === $amount || null === $amount ) {
        return '';
    }
    $amount = (float) $amount;
    // Format as "$590.00"
    return '$' . number_format( $amount, 2, '.', ',' );
};

$split_money = function( $amount ) use ( $format_money ) {
    // Returns ['$590', '.00'] for use with the <small> decimal styling
    $formatted = $format_money( $amount );
    if ( ! $formatted ) {
        return array( '', '' );
    }
    $dot = strrpos( $formatted, '.' );
    if ( false === $dot ) {
        return array( $formatted, '' );
    }
    return array( substr( $formatted, 0, $dot ), substr( $formatted, $dot ) );
};

$calc_savings = function( $member, $standard ) {
    $member   = (float) $member;
    $standard = (float) $standard;
    if ( $standard <= 0 || $member <= 0 || $member >= $standard ) {
        return array( 'save' => 0, 'percent' => 0 );
    }
    $save    = $standard - $member;
    $percent = (int) round( ( $save / $standard ) * 100 );
    return array( 'save' => $save, 'percent' => $percent );
};

/**
 * Build the urgency label per booking type. Returns '' if `bookingsRemaining`
 * is null OR >= 10.
 */
$urgency_label = function( $booking_type, $remaining ) {
    if ( '' === $remaining || null === $remaining ) return '';
    $remaining = (int) $remaining;
    if ( $remaining >= 10 ) return '';

    switch ( $booking_type ) {
        case 'rooms':
            return sprintf( 'Last %d rooms at this rate', $remaining );
        case 'session':
            return sprintf( 'Only %d sessions remaining this week', $remaining );
        case 'bookings':
        default:
            return sprintf( 'Only %d bookings remaining this weekend', $remaining );
    }
};

/**
 * Convert an expiresAt value (ISO 8601 string or unix int) into a unix timestamp.
 * Returns 0 if the value is empty / invalid / already past.
 */
$parse_expires_at = function( $raw ) {
    if ( empty( $raw ) ) return 0;
    $ts = is_numeric( $raw ) ? (int) $raw : strtotime( (string) $raw );
    if ( ! $ts || $ts <= time() ) return 0;
    return $ts;
};

/**
 * Get the primary category term for a post. Yoast key first, then our fallback,
 * then the first attached term.
 */
$get_primary_term = function( $post_id ) {
    $primary_id = get_post_meta( $post_id, '_yoast_wpseo_primary_' . LTV_Sync_CPT::TAXONOMY, true );
    if ( ! $primary_id ) {
        $primary_id = get_post_meta( $post_id, '_ltv_wm_primary_term_id', true );
    }
    if ( $primary_id ) {
        $term = get_term( (int) $primary_id, LTV_Sync_CPT::TAXONOMY );
        if ( $term && ! is_wp_error( $term ) ) {
            return $term;
        }
    }
    $terms = get_the_terms( $post_id, LTV_Sync_CPT::TAXONOMY );
    if ( $terms && ! is_wp_error( $terms ) ) {
        return $terms[0];
    }
    return null;
};

// ─── Find the featured post + the rest ────────────────────────────────────────
$featured_post_ids = get_posts( array(
        'post_type'      => LTV_Sync_CPT::POST_TYPE,
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_query'     => array(
                array(
                        'key'     => LTV_Sync_Sync::ACF_IS_FEATURED,
                        'value'   => array( '1', 1, 'true', true ),
                        'compare' => 'IN',
                ),
        ),
        'orderby'        => 'date',
        'order'          => 'DESC',
) );

$featured_post_id = ! empty( $featured_post_ids ) ? (int) $featured_post_ids[0] : 0;

$standard_query_args = array(
        'post_type'      => LTV_Sync_CPT::POST_TYPE,
        'post_status'    => 'publish',
        'posts_per_page' => 20,
        'orderby'        => 'date',
        'order'          => 'DESC',
);
if ( $featured_post_id ) {
    $standard_query_args['post__not_in'] = array( $featured_post_id );
}
$standard_query = new WP_Query( $standard_query_args );

require LTV_SYNC_BASE_PATH . 'templates/header-wealth-market.php';
?>
<style id="ltv-vault-styles">
    :root {
        --gold: #c9a84c;
        --gold2: #e2c97e;
        --gold3: rgba(201,168,76,.12);
        --bg: #0b0a08;
        --surface: #131210;
        --surface2: #1a1815;
        --surface3: #201e1a;
        --line: #252219;
        --line2: #332f24;
        --text: #ede5d4;
        --muted: #7a7060;
        --dim: #a09080;
        --red: #c45c3a;
        --shadow: 0 32px 96px rgba(0,0,0,.6);
    }

    h1, h2, h3, h4, h5, h6 {
        color: var(--text);
    }

    body::after {
        content: '';
        position: fixed;
        top: -200px;
        left: 50%;
        transform: translateX(-50%);
        width: 900px;
        height: 500px;
        background: radial-gradient(ellipse, rgba(201, 168, 76, .06), transparent 70%);
        pointer-events: none;
        z-index: 0;
    }

    .ltv-vault { background: var(--bg); color: var(--text); font-family: 'DM Mono', monospace; min-height: 100vh; position: relative; }
    .ltv-vault::before { content:''; position:fixed; inset:0; pointer-events:none; opacity:.5;
        background-image: url('data:image/svg+xml,<svg viewBox="0 0 256 256" xmlns="http://www.w3.org/2000/svg"><filter id="n"><feTurbulence type="fractalNoise" baseFrequency="0.85" numOctaves="4" stitchTiles="stitch"/></filter><rect width="100%25" height="100%25" filter="url(%23n)" opacity=".05"/></svg>'); }
    .ltv-vault a { text-decoration:none; color:inherit; }
    .ltv-vault .wrap { max-width: 1200px; margin: 0 auto; padding: 0 24px; position:relative; z-index:1; }

    /* Hero */
    .ltv-vault .hero { position:relative; padding:80px 24px 52px; text-align:center; overflow:hidden; }
    .ltv-vault .hero-glow { position:absolute; bottom:-60px; left:50%; transform:translateX(-50%); width:600px; height:280px; background:radial-gradient(ellipse,rgba(201,168,76,.09),transparent 65%); pointer-events:none; }
    .ltv-vault .eyebrow { display:inline-flex; align-items:center; gap:10px; font-size:.55rem; letter-spacing:.42em; text-transform:uppercase; color:var(--gold); margin-bottom:22px; }
    .ltv-vault .eyebrow::before, .ltv-vault .eyebrow::after { content:''; width:20px; height:1px; background:var(--gold); opacity:.5; }
    .ltv-vault .hero h1 { font-family:'Cormorant Garamond',serif; font-weight:300; font-size:clamp(2.8rem,7vw,5.8rem); line-height:1; letter-spacing:-.01em; margin: 0; }
    .ltv-vault .hero h1 em { font-style:italic; color:var(--gold2); font-weight:400; }
    .ltv-vault .hero-desc { max-width:580px; margin:20px auto 0; color:var(--muted); font-size:.72rem; line-height:1.95; letter-spacing:.03em; }

    /* Filters */
    .ltv-vault .filter-bar { display:flex; gap:6px; overflow-x:auto; padding:28px 24px 8px; scrollbar-width:none; }
    .ltv-vault .filter-bar::-webkit-scrollbar { display:none; }
    .ltv-vault .chip { font:inherit; font-size:.57rem; letter-spacing:.2em; text-transform:uppercase; padding:7px 14px; border:1px solid var(--line); background:transparent; color:var(--muted); cursor:pointer; white-space:nowrap; transition:all .18s; flex-shrink:0; }
    .ltv-vault .chip:hover { border-color:var(--line2); color:var(--dim); }
    .ltv-vault .chip.active { border-color:var(--gold); color:var(--gold); background:var(--gold3); }

    /* Grid */
    .ltv-vault .grid { display:grid; grid-template-columns:1fr 1fr; gap:1px; background:var(--line); margin:16px auto 48px; max-width:1200px; border:1px solid var(--line); }

    /* Featured card */
    .ltv-vault .card.featured { grid-column:1 / -1; display:grid; grid-template-columns:1fr 1fr; min-height:360px; }
    .ltv-vault .card.featured .card-body { padding:34px 32px; }
    .ltv-vault .card.featured .card-visual { position:relative; overflow:hidden; border-left:1px solid var(--line); }
    .ltv-vault .card.featured .card-visual img { width:100%; height:100%; object-fit:cover; display:block; opacity:.72; transition:opacity .5s, transform .7s ease; }
    .ltv-vault .card.featured:hover .card-visual img { opacity:.86; transform:scale(1.04); }
    .ltv-vault .card.featured .card-visual::after { content:''; position:absolute; inset:0; background:linear-gradient(120deg,rgba(11,10,8,.55) 0%,rgba(11,10,8,.05) 55%,transparent 100%); pointer-events:none; }
    .ltv-vault .visual-caption { position:absolute; bottom:18px; left:18px; z-index:2; font-size:.49rem; letter-spacing:.28em; text-transform:uppercase; color:rgba(237,229,212,.45); }

    /* Standard cards */
    .ltv-vault .card { background:var(--surface); position:relative; overflow:hidden; transition:background .2s; display:flex; flex-direction:column; }
    .ltv-vault .card:hover { background:var(--surface2); }
    .ltv-vault .card-image { width:100%; height:186px; overflow:hidden; position:relative; flex-shrink:0; }
    .ltv-vault .card-image img { width:100%; height:100%; object-fit:cover; display:block; opacity:.65; filter:saturate(.7); transition:opacity .45s,transform .65s ease,filter .45s; }
    .ltv-vault .card:hover .card-image img { opacity:.82; transform:scale(1.05); filter:saturate(.9); }
    .ltv-vault .card-image::after { content:''; position:absolute; bottom:0; left:0; right:0; height:65%; background:linear-gradient(to bottom,transparent,var(--surface)); pointer-events:none; transition:background .2s; }
    .ltv-vault .card:hover .card-image::after { background:linear-gradient(to bottom,transparent,var(--surface2)); }

    /* Category accents */
    .ltv-vault .card[data-cat="travel"]    { border-top:2px solid #4a7faa; }
    .ltv-vault .card[data-cat="dining"]    { border-top:2px solid #a06060; }
    .ltv-vault .card[data-cat="wellness"]  { border-top:2px solid #6a8f6a; }
    .ltv-vault .card[data-cat="hotels"]    { border-top:2px solid var(--gold); }
    .ltv-vault .card[data-cat="lifestyle"] { border-top:2px solid #8a72a8; }

    .ltv-vault .card-body { padding:20px 26px 24px; flex:1; }
    .ltv-vault .cat-tag { display:inline-flex; align-items:center; gap:8px; font-size:.54rem; letter-spacing:.28em; text-transform:uppercase; color:var(--muted); margin-bottom:12px; }
    .ltv-vault .cat-dot { width:5px; height:5px; border-radius:50%; flex-shrink:0; }
    .ltv-vault [data-cat="travel"]    .cat-dot { background:#4a7faa; }
    .ltv-vault [data-cat="dining"]    .cat-dot { background:#a06060; }
    .ltv-vault [data-cat="wellness"]  .cat-dot { background:#6a8f6a; }
    .ltv-vault [data-cat="hotels"]    .cat-dot { background:var(--gold); }
    .ltv-vault [data-cat="lifestyle"] .cat-dot { background:#8a72a8; }

    .ltv-vault .card-title { font-family:'Cormorant Garamond',serif; font-size:1.6rem; font-weight:400; line-height:1.05; margin-bottom:6px; }
    .ltv-vault .card.featured .card-title { font-size:2rem; }
    .ltv-vault .card-sub { color:var(--muted); font-size:.62rem; letter-spacing:.06em; line-height:1.7; }
    .ltv-vault .divider { height:1px; background:var(--line); margin:18px 0; }

    /* Pricing */
    .ltv-vault .pricing-row { display:flex; align-items:flex-end; justify-content:space-between; gap:12px; }
    .ltv-vault .price-label { font-size:.52rem; letter-spacing:.22em; text-transform:uppercase; color:var(--muted); margin-bottom:4px; }
    .ltv-vault .price-amount { font-family:'Cormorant Garamond',serif; font-size:2.4rem; font-weight:400; color:var(--gold); line-height:1; }
    .ltv-vault .price-amount small { font-size:.5em; color:var(--gold); }
    .ltv-vault .save-badge { display:inline-flex; align-items:center; gap:5px; margin-top:7px; padding:3px 8px; background:rgba(201,168,76,.1); border:1px solid rgba(201,168,76,.25); font-size:.5rem; letter-spacing:.15em; text-transform:uppercase; color:var(--gold2); }
    .ltv-vault .save-badge::before { content:'▼'; font-size:.5em; }
    .ltv-vault .standard-block { text-align:right; }
    .ltv-vault .standard-amount { font-family:'Cormorant Garamond',serif; font-size:1.2rem; color:var(--dim); text-decoration:line-through; text-decoration-color:var(--muted); line-height:1; }

    /* Urgency */
    .ltv-vault .urgency-row { display:flex; align-items:center; gap:7px; margin-top:12px; font-size:.56rem; letter-spacing:.12em; text-transform:uppercase; color:var(--red); }
    .ltv-vault .urgency-row::before { content:''; width:5px; height:5px; border-radius:50%; background:var(--red); flex-shrink:0; animation: ltv-blink 1.4s ease-in-out infinite; }
    @keyframes ltv-blink { 0%,100%{opacity:1} 50%{opacity:.3} }

    /* Buttons */
    .ltv-vault .btn-primary { display:block; width:100%; margin-top:18px; padding:13px 14px; font:inherit; font-size:.58rem; letter-spacing:.26em; text-transform:uppercase; text-align:center; background:transparent; border:1px solid var(--gold); color:var(--gold); cursor:pointer; transition:all .2s; position:relative; overflow:hidden; }
    .ltv-vault .btn-primary::before { content:''; position:absolute; inset:0; background:var(--gold); transform:translateX(-101%); transition:transform .25s ease; }
    .ltv-vault .btn-primary:hover::before { transform:translateX(0); }
    .ltv-vault .btn-primary span { position:relative; z-index:1; }
    .ltv-vault .btn-primary:hover span { color:var(--bg); }

    /* Modal */
    .ltv-vault .modal-backdrop { display:none; position:fixed; inset:0; z-index:200; background:rgba(0,0,0,.85); backdrop-filter:blur(12px); align-items:center; justify-content:center; padding:20px; }
    .ltv-vault .modal-backdrop.open { display:flex; }
    .ltv-vault .modal { width:min(440px,100%); background:var(--surface); border:1px solid var(--line2); box-shadow:var(--shadow); padding:36px 30px 30px; position:relative; animation: ltv-modal-in .25s ease; }
    @keyframes ltv-modal-in { from{opacity:0; transform:translateY(16px);} to{opacity:1; transform:translateY(0);} }
    .ltv-vault .modal-close { position:absolute; right:14px; top:14px; background:none; border:none; color:var(--muted); font-size:1rem; cursor:pointer; padding:4px 8px; }
    .ltv-vault .modal-close:hover { color:var(--text); }
    .ltv-vault .modal-eyebrow { font-size:.52rem; letter-spacing:.35em; text-transform:uppercase; color:var(--gold); margin-bottom:10px; display:flex; align-items:center; gap:8px; }
    .ltv-vault .modal-eyebrow::before { content:''; width:16px; height:1px; background:var(--gold); }
    .ltv-vault .modal h2 { font-family:'Cormorant Garamond',serif; font-size:2rem; font-weight:400; line-height:1.05; margin-bottom:8px; }
    .ltv-vault .modal-desc { font-size:.65rem; color:var(--muted); line-height:1.85; margin-bottom:20px; }
    .ltv-vault .code-box { border:1px solid var(--line2); background:var(--surface2); padding:20px; text-align:center; margin-bottom:16px; position:relative; }
    .ltv-vault .code-box::before { content:''; position:absolute; top:0; left:0; right:0; height:2px; background:linear-gradient(90deg,transparent,var(--gold),transparent); }
    .ltv-vault .code-label-sm { font-size:.5rem; letter-spacing:.28em; text-transform:uppercase; color:var(--muted); margin-bottom:10px; }
    .ltv-vault .code-value { font-family:'Cormorant Garamond',serif; font-size:2.2rem; letter-spacing:.32em; color:var(--gold); line-height:1; }
    .ltv-vault .code-sub-info { margin-top:8px; font-size:.54rem; color:var(--dim); letter-spacing:.06em; }
    .ltv-vault .modal-note { font-size:.54rem; color:var(--muted); line-height:1.7; margin-bottom:18px; }

    /* Responsive */
    @media (max-width: 720px) {
        .ltv-vault .grid { grid-template-columns:1fr; margin:16px 16px 48px; }
        .ltv-vault .card.featured { grid-template-columns:1fr; }
        .ltv-vault .card.featured .card-visual { height:220px; border-left:none; border-top:1px solid var(--line); }
        .ltv-vault .wrap { padding:0 16px; }
        .ltv-vault .filter-bar { padding:28px 16px 8px; }
    }

    /* Savings bar (members) */
    .ltv-vault .savings-bar { display:flex; align-items:center; justify-content:center; gap:24px; margin:0 auto; padding:12px 20px; max-width:1200px; background:linear-gradient(90deg,transparent,rgba(201,168,76,.07),transparent); border:1px solid var(--line2); border-top:1px solid rgba(201,168,76,.2); }
    .ltv-vault .savings-item { display:flex; align-items:baseline; gap:7px; font-size:.56rem; letter-spacing:.18em; text-transform:uppercase; color:var(--muted); }
    .ltv-vault .savings-item strong { font-family:'Cormorant Garamond',serif; font-size:1.1rem; color:var(--gold2); font-weight:400; letter-spacing:0; }
    .ltv-vault .savings-sep { width:1px; height:24px; background:var(--line2); }
    @media (max-width: 720px) { .ltv-vault .savings-bar { flex-wrap:wrap; gap:12px; margin:0 16px; } }

    /* ─── Additions: topbar, footer, guest strip, lock overlays, countdown ─── */

    /* Topbar */
    .ltv-topbar { position:sticky; top:0; z-index:100; background:rgba(11,10,8,.94); backdrop-filter:blur(24px); border-bottom:1px solid var(--line); }
    .ltv-nav { height:64px; display:flex; align-items:center; justify-content:space-between; max-width:1200px; margin:0 auto; padding:0 24px; }
    .ltv-brand { font-family:'Cormorant Garamond',serif; font-size:1.1rem; font-weight:400; letter-spacing:.42em; text-transform:uppercase; color:var(--gold) !important; display:flex; align-items:center; gap:12px; text-decoration:none; }
    .ltv-brand-sep { width:28px; height:1px; background:linear-gradient(90deg,var(--gold),transparent); }
    .ltv-nav-meta { display:flex; align-items:center; gap:16px; }
    .ltv-member-pill { display:flex; align-items:center; gap:8px; padding:5px 12px 5px 8px; border:1px solid var(--line2); background:var(--gold3); }
    .ltv-pulse { width:7px; height:7px; border-radius:50%; background:var(--gold); box-shadow:0 0 0 0 rgba(201,168,76,.5); animation:ltv-pulse 2s infinite; }
    @keyframes ltv-pulse { 0%{box-shadow:0 0 0 0 rgba(201,168,76,.5);} 70%{box-shadow:0 0 0 6px rgba(201,168,76,0);} 100%{box-shadow:0 0 0 0 rgba(201,168,76,0);} }
    .ltv-member-pill span { font-size:.58rem; letter-spacing:.14em; text-transform:uppercase; color:var(--gold2); }
    .ltv-auth-btn { font-size:.6rem; letter-spacing:.2em; text-transform:uppercase; padding:9px 16px; background:transparent; border:1px solid var(--line2); color:var(--dim); cursor:pointer; transition:all .2s; display:inline-block; text-decoration:none; }
    .ltv-auth-btn:hover { border-color:var(--gold); color:var(--gold); background:var(--gold3); }

    /* Footer */
    .ltv-footer {
        padding: 24px 24px 40px !important;
        text-align: center;
        border-top: 1px solid var(--line);
        font-size: .52rem;
        letter-spacing: .24em;
        text-transform: uppercase;
        color: var(--muted);
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 16px;
        font-family: 'DM Mono', monospace;
    }
    .ltv-footer::before { content: ''; flex: 1; max-width: 80px; height: 1px; background: linear-gradient(90deg, transparent, var(--line2)); }
    .ltv-footer::after  { content: ''; flex: 1; max-width: 80px; height: 1px; background: linear-gradient(270deg, transparent, var(--line2)); }

    /* Join strip (guests) */
    .ltv-vault .ltv-join-strip { display:flex; align-items:center; justify-content:center; gap:20px; flex-wrap:wrap; margin:28px auto 0; padding:18px 24px; border:1px solid var(--line2); background:linear-gradient(90deg,transparent,rgba(201,168,76,.05),transparent); max-width:1200px; }
    .ltv-vault .ltv-join-strip p { font-size:.62rem; color:var(--muted); letter-spacing:.04em; line-height:1.6; max-width:360px; }
    .ltv-vault .ltv-join-strip p strong { color:var(--text); }
    .ltv-vault .ltv-join-btn-inline { font-size:.58rem; letter-spacing:.22em; text-transform:uppercase; padding:11px 22px; background:transparent; border:1px solid var(--gold); color:var(--gold); cursor:pointer; transition:all .2s; white-space:nowrap; flex-shrink:0; display:inline-block; text-decoration:none; }
    .ltv-vault .ltv-join-btn-inline:hover { background:var(--gold); color:var(--bg); }
    @media (max-width: 720px) { .ltv-vault .ltv-join-strip { margin:28px 16px 0; } }

    /* Locked price overlays (guests) */
    .ltv-vault .ltv-locked-wrap { position:relative; }
    .ltv-vault .ltv-price-blur { filter:blur(8px); user-select:none; pointer-events:none; }
    .ltv-vault .ltv-lock-overlay { position:absolute; inset:-8px; display:flex; align-items:center; justify-content:center; background:rgba(11,10,8,.55); backdrop-filter:blur(2px); }
    .ltv-vault .ltv-lock-cta-inner { display:flex; flex-direction:column; align-items:center; gap:6px; padding:10px 16px; border:1px solid var(--line2); background:rgba(20,18,16,.7); cursor:pointer; transition:all .2s; text-decoration:none; }
    .ltv-vault .ltv-lock-cta-inner:hover { border-color:var(--gold); background:var(--gold3); }
    .ltv-vault .ltv-lock-icon { font-size:.85rem; color:var(--muted); }
    .ltv-vault .ltv-lock-text { font-size:.52rem; letter-spacing:.22em; text-transform:uppercase; color:var(--dim); }

    /* Ghost button (guest unlock) */
    .ltv-vault .btn-ghost { display:block; width:100%; margin-top:10px; padding:11px 14px; font-family:'DM Mono',monospace; font-size:.56rem; letter-spacing:.2em; text-transform:uppercase; text-align:center; background:transparent; border:1px solid var(--line); color:var(--muted); cursor:pointer; transition:all .2s; text-decoration:none; box-sizing:border-box; }
    .ltv-vault .btn-ghost:hover { border-color:var(--gold); color:var(--gold); }

    /* Countdown */
    .ltv-vault .countdown { display:flex; align-items:center; gap:8px; margin-top:12px; padding:9px 12px; background:var(--surface3); border:1px solid var(--line); width:fit-content; }
    .ltv-vault .count-unit { text-align:center; }
    .ltv-vault .count-num { display:block; font-family:'Cormorant Garamond',serif; font-size:1.2rem; color:var(--text); line-height:1; }
    .ltv-vault .count-lbl { font-size:.44rem; letter-spacing:.14em; text-transform:uppercase; color:var(--muted); }
    .ltv-vault .count-sep { color:var(--line2); font-size:1rem; padding-bottom:4px; }
</style>

<div class="ltv-vault">
    <header class="ltv-topbar">
        <div class="wrap ltv-nav">
            <a class="ltv-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
                <div class="ltv-brand-sep"></div>The Vault
            </a>
            <div class="ltv-nav-meta">
                <?php if ( is_user_logged_in() ) : ?>
                    <div class="ltv-member-pill">
                        <div class="ltv-pulse"></div>
                        <span>Gold Member</span>
                    </div>
                    <a class="ltv-auth-btn" href="<?php echo esc_url( wp_logout_url( get_permalink() ) ); ?>">Sign Out</a>
                <?php else : ?>
                    <a class="ltv-auth-btn" href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>">Request Access</a>
                <?php endif; ?>
            </div>
        </div>
    </header>


    <!-- Hero -->
    <section class="hero wrap">
        <div class="hero-glow"></div>
        <div class="eyebrow">Curated Partner Benefits · Sydney &amp; Beyond</div>
        <h1>Access <em>Beyond</em><br>the Ordinary</h1>
        <p class="hero-desc">Exclusive partner rates across travel, dining, wellness and lifestyle — visible to all, unlocked only for members.</p>
    </section>

    <?php if ( is_user_logged_in() ) : ?>
        <!-- Savings bar (logged-in members) -->
        <div class="savings-bar wrap">
            <div class="savings-item"><strong>$247</strong> saved this year</div>
            <div class="savings-sep"></div>
            <div class="savings-item"><strong>3</strong> offers claimed this month</div>
            <div class="savings-sep"></div>
            <div class="savings-item">Next tier at <strong>$500</strong></div>
        </div>
    <?php else : ?>
        <!-- Join strip (guests) -->
        <div class="ltv-join-strip wrap">
            <p>Member rates are <strong>15–55% below</strong> retail across every category. Prices are visible once you join.</p>
            <a class="ltv-join-btn-inline" href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>">Join The Vault</a>
        </div>
    <?php endif; ?>

    <!-- Filters -->
    <div class="filter-bar wrap">
        <button class="chip active" data-filter="all">All Benefits</button>
        <?php
        $filter_terms = get_terms( array(
                'taxonomy'   => LTV_Sync_CPT::TAXONOMY,
                'hide_empty' => true,
        ) );
        if ( ! is_wp_error( $filter_terms ) ) {
            foreach ( $filter_terms as $term ) {
                printf(
                        '<button class="chip" data-filter="%s">%s</button>',
                        esc_attr( $term->slug ),
                        esc_html( $term->name )
                );
            }
        }
        ?>
    </div>

    <!-- Grid -->
    <section class="grid wrap" id="ltv-grid">

        <?php
        // ─── Featured card ───────────────────────────────────────────────
        if ( $featured_post_id ) :
            $fp                = get_post( $featured_post_id );
            $primary_term      = $get_primary_term( $featured_post_id );
            $cat_slug          = $primary_term ? $primary_term->slug : '';
            $cat_name          = $primary_term ? $primary_term->name : '';
            $member_rate       = $get_field_value( LTV_Sync_Sync::ACF_MEMBER_RATE,     $featured_post_id );
            $standard_rate     = $get_field_value( LTV_Sync_Sync::ACF_STANDARD_RATE,   $featured_post_id );
            $booking_type      = $get_field_value( LTV_Sync_Sync::ACF_BOOKING_TYPE,    $featured_post_id );
            $bookings_remain   = $get_field_value( LTV_Sync_Sync::ACF_BOOKINGS_REMAIN, $featured_post_id );
            $redemption_code   = $get_field_value( LTV_Sync_Sync::ACF_REDEMPTION_CODE, $featured_post_id );
            $location          = $get_field_value( LTV_Sync_Sync::ACF_LOCATION,        $featured_post_id );
            $tags_raw          = $get_field_value( LTV_Sync_Sync::ACF_TAGS,            $featured_post_id );
            $cta_label         = $get_field_value( LTV_Sync_Sync::ACF_CTA_LABEL,       $featured_post_id ) ?: 'Book This Rate';
            $expires_at_raw    = $get_field_value( LTV_Sync_Sync::ACF_EXPIRES_AT,      $featured_post_id );
            $expires_at_ts     = $parse_expires_at( $expires_at_raw );

            $tags = $tags_raw ? array_filter( array_map( 'trim', explode( '|', (string) $tags_raw ) ) ) : array();

            $sub_parts = array();
            if ( $location ) $sub_parts[] = $location;
            foreach ( $tags as $tag ) $sub_parts[] = $tag;
            $sub_line  = implode( ' · ', $sub_parts );

            $savings   = $calc_savings( $member_rate, $standard_rate );
            list( $m_dollar, $m_decimal ) = $split_money( $member_rate );

            $bg_url    = get_the_post_thumbnail_url( $featured_post_id, 'large' );
            $urgency   = $urgency_label( $booking_type, $bookings_remain );
            $title     = get_the_title( $featured_post_id );
            ?>
            <article class="card featured" data-cat="<?php echo esc_attr( $cat_slug ); ?>" data-category="<?php echo esc_attr( $cat_slug ); ?>">
                <div class="card-body">
                    <div class="cat-tag">
                        <div class="cat-dot"></div>
                        <?php echo esc_html( $cat_name ); ?> · Featured Offer
                    </div>
                    <div class="card-title"><?php echo wp_kses_post( $title ); ?></div>
                    <?php if ( $sub_line ) : ?>
                        <div class="card-sub"><?php echo esc_html( $sub_line ); ?></div>
                    <?php endif; ?>
                    <div class="divider"></div>

                    <?php if ( is_user_logged_in() ) : ?>
                        <div class="pricing-row">
                            <div class="member-price-block">
                                <div class="price-label">Member rate</div>
                                <div class="price-amount"><?php echo esc_html( $m_dollar ); ?><small><?php echo esc_html( $m_decimal ); ?></small></div>
                                <?php if ( $savings['save'] > 0 ) : ?>
                                    <div class="save-badge">Save <?php echo esc_html( $format_money( $savings['save'] ) ); ?> · <?php echo esc_html( $savings['percent'] ); ?>% off</div>
                                <?php endif; ?>
                            </div>
                            <div class="standard-block">
                                <div class="price-label">Standard rate</div>
                                <div class="standard-amount"><?php echo esc_html( $format_money( $standard_rate ) ); ?></div>
                            </div>
                        </div>

                        <?php if ( $expires_at_ts ) : ?>
                            <div class="countdown" data-expires="<?php echo esc_attr( $expires_at_ts ); ?>">
                                <div class="count-unit"><span class="count-num" data-unit="h">--</span><span class="count-lbl">hrs</span></div>
                                <div class="count-sep">:</div>
                                <div class="count-unit"><span class="count-num" data-unit="m">--</span><span class="count-lbl">min</span></div>
                                <div class="count-sep">:</div>
                                <div class="count-unit"><span class="count-num" data-unit="s">--</span><span class="count-lbl">sec</span></div>
                            </div>
                        <?php elseif ( $urgency ) : ?>
                            <div class="urgency-row"><?php echo esc_html( $urgency ); ?></div>
                        <?php endif; ?>

                        <button
                                class="btn-primary"
                                data-code="<?php echo esc_attr( $redemption_code ); ?>"
                                data-title="<?php echo esc_attr( $title ); ?>"
                                data-price="<?php echo esc_attr( $format_money( $member_rate ) ); ?>"
                                data-desc="<?php echo esc_attr( $sub_line ); ?>"
                        ><span><?php echo esc_html( $cta_label ); ?></span></button>
                    <?php else : ?>
                        <div class="ltv-locked-wrap">
                            <div class="ltv-price-blur pricing-row">
                                <div class="member-price-block">
                                    <div class="price-label">Member rate</div>
                                    <div class="price-amount"><?php echo esc_html( $m_dollar ); ?><small><?php echo esc_html( $m_decimal ); ?></small></div>
                                    <?php if ( $savings['save'] > 0 ) : ?>
                                        <div class="save-badge">Save <?php echo esc_html( $format_money( $savings['save'] ) ); ?> · <?php echo esc_html( $savings['percent'] ); ?>% off</div>
                                    <?php endif; ?>
                                </div>
                                <div class="standard-block">
                                    <div class="price-label">Standard rate</div>
                                    <div class="standard-amount"><?php echo esc_html( $format_money( $standard_rate ) ); ?></div>
                                </div>
                            </div>
                            <div class="ltv-lock-overlay">
                                <a class="ltv-lock-cta-inner" href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>">
                                    <div class="ltv-lock-icon">⊙</div>
                                    <div class="ltv-lock-text">Sign in to unlock member rate</div>
                                </a>
                            </div>
                        </div>
                        <?php if ( $urgency && ! $expires_at_ts ) : ?>
                            <div class="urgency-row"><?php echo esc_html( $urgency ); ?></div>
                        <?php endif; ?>
                        <a class="btn-ghost" href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>">Unlock Rate</a>
                    <?php endif; ?>
                </div>

                <div class="card-visual">
                    <?php if ( $bg_url ) : ?>
                        <img src="<?php echo esc_url( $bg_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy"/>
                    <?php endif; ?>
                    <?php if ( $location ) : ?>
                        <div class="visual-caption"><?php echo esc_html( $location ); ?></div>
                    <?php endif; ?>
                </div>
            </article>
        <?php endif; ?>

        <?php
        // ─── Standard cards ──────────────────────────────────────────────
        if ( $standard_query->have_posts() ) :
            while ( $standard_query->have_posts() ) :
                $standard_query->the_post();
                $pid               = get_the_ID();
                $primary_term      = $get_primary_term( $pid );
                $cat_slug          = $primary_term ? $primary_term->slug : '';
                $cat_name          = $primary_term ? $primary_term->name : '';

                $member_rate       = $get_field_value( LTV_Sync_Sync::ACF_MEMBER_RATE,     $pid );
                $standard_rate     = $get_field_value( LTV_Sync_Sync::ACF_STANDARD_RATE,   $pid );
                $booking_type      = $get_field_value( LTV_Sync_Sync::ACF_BOOKING_TYPE,    $pid );
                $bookings_remain   = $get_field_value( LTV_Sync_Sync::ACF_BOOKINGS_REMAIN, $pid );
                $redemption_code   = $get_field_value( LTV_Sync_Sync::ACF_REDEMPTION_CODE, $pid );
                $location          = $get_field_value( LTV_Sync_Sync::ACF_LOCATION,        $pid );
                $tags_raw          = $get_field_value( LTV_Sync_Sync::ACF_TAGS,            $pid );
                $secondary_label   = $get_field_value( LTV_Sync_Sync::ACF_SECONDARY_LABEL, $pid );
                $cta_label         = $get_field_value( LTV_Sync_Sync::ACF_CTA_LABEL,       $pid ) ?: 'Claim Benefit';
                $expires_at_raw    = $get_field_value( LTV_Sync_Sync::ACF_EXPIRES_AT,      $pid );
                $expires_at_ts     = $parse_expires_at( $expires_at_raw );

                $tags = $tags_raw ? array_filter( array_map( 'trim', explode( '|', (string) $tags_raw ) ) ) : array();
                $sub_parts = array();
                if ( $location ) $sub_parts[] = $location;
                foreach ( $tags as $tag ) $sub_parts[] = $tag;
                $sub_line = implode( ' · ', $sub_parts );

                $savings = $calc_savings( $member_rate, $standard_rate );
                list( $m_dollar, $m_decimal ) = $split_money( $member_rate );

                $img_url = get_the_post_thumbnail_url( $pid, 'medium_large' );
                $urgency = $urgency_label( $booking_type, $bookings_remain );
                $title   = get_the_title();
                ?>
                <article class="card" data-cat="<?php echo esc_attr( $cat_slug ); ?>" data-category="<?php echo esc_attr( $cat_slug ); ?>">
                    <?php if ( $img_url ) : ?>
                        <div class="card-image">
                            <img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy"/>
                        </div>
                    <?php endif; ?>
                    <div class="card-body">
                        <div class="cat-tag">
                            <div class="cat-dot"></div>
                            <?php echo esc_html( $cat_name ); ?><?php echo $secondary_label ? ' · ' . esc_html( $secondary_label ) : ''; ?>
                        </div>
                        <div class="card-title"><?php echo wp_kses_post( $title ); ?></div>
                        <?php if ( $sub_line ) : ?>
                            <div class="card-sub"><?php echo esc_html( $sub_line ); ?></div>
                        <?php endif; ?>
                        <div class="divider"></div>

                        <?php if ( is_user_logged_in() ) : ?>
                            <div class="pricing-row">
                                <div class="member-price-block">
                                    <div class="price-label">Member rate</div>
                                    <div class="price-amount"><?php echo esc_html( $m_dollar ); ?><small><?php echo esc_html( $m_decimal ); ?></small></div>
                                    <?php if ( $savings['save'] > 0 ) : ?>
                                        <div class="save-badge">Save <?php echo esc_html( $format_money( $savings['save'] ) ); ?> · <?php echo esc_html( $savings['percent'] ); ?>% off</div>
                                    <?php endif; ?>
                                </div>
                                <div class="standard-block">
                                    <div class="price-label">Standard rate</div>
                                    <div class="standard-amount"><?php echo esc_html( $format_money( $standard_rate ) ); ?></div>
                                </div>
                            </div>

                            <?php if ( $expires_at_ts ) : ?>
                                <div class="countdown" data-expires="<?php echo esc_attr( $expires_at_ts ); ?>">
                                    <div class="count-unit"><span class="count-num" data-unit="h">--</span><span class="count-lbl">hrs</span></div>
                                    <div class="count-sep">:</div>
                                    <div class="count-unit"><span class="count-num" data-unit="m">--</span><span class="count-lbl">min</span></div>
                                    <div class="count-sep">:</div>
                                    <div class="count-unit"><span class="count-num" data-unit="s">--</span><span class="count-lbl">sec</span></div>
                                </div>
                            <?php elseif ( $urgency ) : ?>
                                <div class="urgency-row"><?php echo esc_html( $urgency ); ?></div>
                            <?php endif; ?>

                            <button
                                    class="btn-primary"
                                    data-code="<?php echo esc_attr( $redemption_code ); ?>"
                                    data-title="<?php echo esc_attr( $title ); ?>"
                                    data-price="<?php echo esc_attr( $format_money( $member_rate ) ); ?>"
                                    data-desc="<?php echo esc_attr( $sub_line ); ?>"
                            ><span><?php echo esc_html( $cta_label ); ?></span></button>
                        <?php else : ?>
                            <div class="ltv-locked-wrap">
                                <div class="ltv-price-blur pricing-row">
                                    <div class="member-price-block">
                                        <div class="price-label">Member rate</div>
                                        <div class="price-amount"><?php echo esc_html( $m_dollar ); ?><small><?php echo esc_html( $m_decimal ); ?></small></div>
                                        <?php if ( $savings['save'] > 0 ) : ?>
                                            <div class="save-badge">Save <?php echo esc_html( $format_money( $savings['save'] ) ); ?> · <?php echo esc_html( $savings['percent'] ); ?>% off</div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="standard-block">
                                        <div class="price-label">Standard rate</div>
                                        <div class="standard-amount"><?php echo esc_html( $format_money( $standard_rate ) ); ?></div>
                                    </div>
                                </div>
                                <div class="ltv-lock-overlay">
                                    <a class="ltv-lock-cta-inner" href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>">
                                        <div class="ltv-lock-icon">⊙</div>
                                        <div class="ltv-lock-text">Members only</div>
                                    </a>
                                </div>
                            </div>
                            <?php if ( $urgency && ! $expires_at_ts ) : ?>
                                <div class="urgency-row"><?php echo esc_html( $urgency ); ?></div>
                            <?php endif; ?>
                            <a class="btn-ghost" href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>">Unlock Rate</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php
            endwhile;
            wp_reset_postdata();
        endif;
        ?>
    </section>

    <!-- Modal -->
    <div class="modal-backdrop" id="ltv-modal">
        <div class="modal">
            <button class="modal-close" type="button" aria-label="Close">✕</button>
            <div class="modal-eyebrow">Benefit Confirmed</div>
            <h2>Your access<br>code is ready</h2>
            <p class="modal-desc">Present this code at the venue. Codes are single-use and valid for the current session only.</p>
            <div class="code-box">
                <div class="code-label-sm">Redemption code</div>
                <div class="code-value" id="ltv-modal-code"></div>
                <div class="code-sub-info" id="ltv-modal-sub"></div>
            </div>
            <p class="modal-note" id="ltv-modal-desc"></p>
            <button class="btn-primary modal-done-btn" type="button"><span>Done</span></button>
        </div>
    </div>

    <?php require LTV_SYNC_BASE_PATH . 'templates/footer-wealth-market.php'; ?>
</div>

<script>
    (function() {
        const grid  = document.getElementById('ltv-grid');
        const modal = document.getElementById('ltv-modal');
        if ( ! grid || ! modal ) return;

        // Filters
        document.querySelectorAll('.ltv-vault .chip').forEach(chip => {
            chip.addEventListener('click', () => {
                document.querySelectorAll('.ltv-vault .chip').forEach(c => c.classList.remove('active'));
                chip.classList.add('active');
                const filter = chip.dataset.filter;
                document.querySelectorAll('.ltv-vault .card').forEach(card => {
                    const cat = card.dataset.category;
                    card.style.display = (filter === 'all' || cat === filter) ? '' : 'none';
                });
            });
        });

        // Modal — wire all .btn-primary cards (skip the modal's own Done button)
        grid.addEventListener('click', e => {
            const btn = e.target.closest('.btn-primary');
            if ( ! btn ) return;
            const code  = btn.dataset.code  || '';
            const title = btn.dataset.title || '';
            const price = btn.dataset.price || '';
            const desc  = btn.dataset.desc  || '';
            document.getElementById('ltv-modal-code').textContent = code;
            document.getElementById('ltv-modal-sub').textContent  = [title, price].filter(Boolean).join(' · ');
            document.getElementById('ltv-modal-desc').textContent = desc;
            modal.classList.add('open');
        });

        modal.addEventListener('click', e => {
            if ( e.target === modal || e.target.classList.contains('modal-close') || e.target.closest('.modal-close') || e.target.classList.contains('modal-done-btn') || e.target.closest('.modal-done-btn') ) {
                modal.classList.remove('open');
            }
        });

        // Countdowns
        const pad = n => String(n).padStart(2, '0');
        function tickCountdowns() {
            const now = Math.floor(Date.now() / 1000);
            document.querySelectorAll('.ltv-vault .countdown').forEach(el => {
                const expires = parseInt(el.dataset.expires, 10);
                if ( ! expires ) return;
                let remaining = expires - now;
                if ( remaining <= 0 ) { el.style.display = 'none'; return; }
                const h = Math.floor(remaining / 3600);
                const m = Math.floor((remaining % 3600) / 60);
                const s = remaining % 60;
                el.querySelector('[data-unit="h"]').textContent = pad(h);
                el.querySelector('[data-unit="m"]').textContent = pad(m);
                el.querySelector('[data-unit="s"]').textContent = pad(s);
            });
        }
        tickCountdowns();
        setInterval(tickCountdowns, 1000);
    })();
</script>