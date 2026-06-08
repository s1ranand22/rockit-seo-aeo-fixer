/**
 * RockIt SEO & AEO Auto-Fixer — Gutenberg Sidebar
 *
 * Source file for build/index.js
 * Built with @wordpress/scripts (webpack)
 *
 * @package rockit-seo-aeo-fixer
 * @version 1.0.2
 * @license GPL-2.0-or-later
 */

import { registerPlugin } from '@wordpress/plugins';
import { PluginSidebar, PluginSidebarMoreMenuItem } from '@wordpress/edit-post';
import { useState } from '@wordpress/element';
import { PanelBody } from '@wordpress/components';

// ── RockIt icon — R in a blue circle ─────────────────────────
const RockItIcon = () => (
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24">
        <circle cx="12" cy="12" r="11" fill="#2271b1"/>
        <text x="12" y="16.5" textAnchor="middle" fontFamily="-apple-system,sans-serif"
              fontWeight="700" fontSize="13" fill="#ffffff">R</text>
    </svg>
);

// ── Score colour helpers ──────────────────────────────────────
const scoreColor = s => s >= 75 ? '#1a6b2f' : s >= 50 ? '#7a4f00' : '#c00';
const barColor   = s => s >= 75 ? '#22c55e' : s >= 50 ? '#f59e0b' : '#ef4444';

/**
 * Plain XHR — bypasses wp.apiFetch middleware entirely to avoid
 * hasQueryArg conflicts with other plugins (Spectra, SureRank, etc.)
 */
function ajaxPost( action, data, cb ) {
    const cfg    = window.rockitCfg || {};
    const url    = cfg.ajaxurl || '/wp-admin/admin-ajax.php';
    const params = new URLSearchParams({
        action,
        nonce:   cfg.nonce   || '',
        post_id: cfg.postId  || '',
        ...data,
    });
    const xhr = new XMLHttpRequest();
    xhr.open( 'POST', url, true );
    xhr.setRequestHeader( 'Content-Type', 'application/x-www-form-urlencoded' );
    xhr.onload = () => {
        try { cb( null, JSON.parse( xhr.responseText ) ); }
        catch ( e ) { cb( 'Bad response' ); }
    };
    xhr.onerror = () => cb( 'Network error' );
    xhr.send( params.toString() );
}

// ── ScoreBar component ────────────────────────────────────────
function ScoreBar( { score, label } ) {
    return (
        <div style={{ marginBottom: 8 }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 2 }}>
                <span style={{ fontSize: 11, color: '#888' }}>{ label }</span>
                { score
                    ? <span style={{ fontSize: 17, fontWeight: 700, color: scoreColor( score ) }}>{ score }/100</span>
                    : null
                }
            </div>
            <div style={{ height: 5, borderRadius: 3, background: '#e0e0e0', overflow: 'hidden' }}>
                { score
                    ? <div style={{ height: '100%', width: score + '%', background: barColor( score ), borderRadius: 3, transition: 'width .8s' }} />
                    : null
                }
            </div>
        </div>
    );
}

// ── Phase indicator (Before / Fixing / After) ─────────────────
function PhaseBar( { phase } ) {
    return (
        <div style={{ display: 'flex', border: '1px solid #e0e0e0', borderRadius: 6, overflow: 'hidden', marginBottom: 12, fontSize: 11 }}>
            { [ 'Before', 'Fixing', 'After' ].map( ( s, i ) => (
                <div key={ i } style={{
                    flex: 1, padding: '5px 4px', textAlign: 'center',
                    borderRight:  i < 2 ? '1px solid #e0e0e0' : 'none',
                    background:   i === phase ? '#f0f6fc' : 'transparent',
                    color:        i === phase ? '#2271b1' : i < phase ? '#1a6b2f' : '#aaa',
                    fontWeight:   i === phase ? 600 : 400,
                }}>
                    { [ '▶ ', '⚡ ', '✓ ' ][ i ] }{ s }
                </div>
            ) ) }
        </div>
    );
}

// ── Single issue row ──────────────────────────────────────────
function IssueRow( { issue, fixed } ) {
    const colors = {
        critical: [ '#fde', '#c00' ],
        warning:  [ '#fff3cd', '#7a4f00' ],
        info:     [ '#e8f4fd', '#0a4f8a' ],
        ok:       [ '#e6f4ea', '#1a6b2f' ],
    };
    const sev          = fixed && ( issue.severity === 'critical' || issue.severity === 'warning' ) ? 'ok' : issue.severity;
    const [ bg, fg ]   = colors[ sev ] || colors.info;
    return (
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: 6, padding: '4px 0', borderBottom: '1px solid #f5f5f5', fontSize: 12 }}>
            <span style={{ flexShrink: 0, padding: '2px 5px', borderRadius: 3, fontSize: 10, fontWeight: 700, textTransform: 'uppercase', background: bg, color: fg }}>
                { sev }
            </span>
            <span style={{ flex: 1, lineHeight: 1.4, textDecoration: sev === 'ok' ? 'line-through' : 'none', color: sev === 'ok' ? '#bbb' : 'inherit' }}>
                { issue.message }
            </span>
            { sev === 'ok' && <span style={{ fontSize: 10, background: '#e6f4ea', color: '#1a6b2f', padding: '1px 5px', borderRadius: 3 }}>✓</span> }
        </div>
    );
}

// ── Auth panel (register / login) ─────────────────────────────
function AuthPanel() {
    const [ mode,    setMode    ] = useState( 'register' );
    const [ name,    setName    ] = useState( '' );
    const [ email,   setEmail   ] = useState( '' );
    const [ loading, setLoading ] = useState( false );
    const [ message, setMessage ] = useState( '' );
    const [ isError, setIsError ] = useState( false );

    function doRegister() {
        if ( ! name )  { setIsError( true ); setMessage( 'Please enter your name.' );  return; }
        if ( ! email ) { setIsError( true ); setMessage( 'Please enter your email.' ); return; }
        setLoading( true ); setMessage( 'Registering...' );
        ajaxPost( 'rockit_register', { name, email }, ( err, res ) => {
            setLoading( false );
            if ( err || ! res.success ) { setIsError( true ); setMessage( err || res.data ); return; }
            setIsError( false );
            setMessage( '✅ Welcome, ' + res.data.name + '! Reloading...' );
            setTimeout( () => location.reload(), 800 );
        } );
    }

    function doLogin() {
        if ( ! email ) { setIsError( true ); setMessage( 'Please enter your email.' ); return; }
        setLoading( true ); setMessage( 'Logging in...' );
        ajaxPost( 'rockit_login', { email }, ( err, res ) => {
            setLoading( false );
            if ( err || ! res.success ) { setIsError( true ); setMessage( err || res.data ); return; }
            setIsError( false );
            setMessage( '✅ Welcome back! Reloading...' );
            setTimeout( () => location.reload(), 800 );
        } );
    }

    const inputStyle = {
        width: '100%', padding: '7px 9px', border: '1px solid #ddd',
        borderRadius: 5, fontSize: 13, boxSizing: 'border-box', marginBottom: 8,
    };
    const btnStyle = ( disabled ) => ( {
        width: '100%', padding: '9px', background: '#2271b1', color: '#fff',
        border: 'none', borderRadius: 5, fontSize: 13, fontWeight: 600,
        cursor: disabled ? 'not-allowed' : 'pointer', opacity: disabled ? 0.6 : 1,
    } );

    return (
        <div style={{ padding: '12px 0', fontFamily: '-apple-system,sans-serif' }}>
            <div style={{ textAlign: 'center', marginBottom: 16 }}>
                <RockItIcon />
                <div style={{ fontSize: 14, fontWeight: 600, margin: '8px 0 2px' }}>RockIt SEO & AEO</div>
                <div style={{ fontSize: 12, color: '#666' }}>Sign in free — no API keys needed.</div>
            </div>

            {/* Tab switcher */}
            <div style={{ display: 'flex', borderBottom: '1px solid #ddd', marginBottom: 12 }}>
                { [ 'register', 'login' ].map( t => (
                    <button key={ t }
                        onClick={ () => { setMode( t ); setMessage( '' ); } }
                        style={{
                            flex: 1, padding: '8px', border: 'none', background: 'none', cursor: 'pointer',
                            fontSize: 13, fontWeight: mode === t ? 600 : 400,
                            borderBottom: '2px solid ' + ( mode === t ? '#2271b1' : 'transparent' ),
                            color: mode === t ? '#2271b1' : '#777',
                        }}>
                        { t === 'register' ? 'Create Account' : 'Already registered' }
                    </button>
                ) ) }
            </div>

            { mode === 'register' && <>
                <input type="text"  placeholder="Your full name" value={ name }  onChange={ e => setName( e.target.value ) }  style={ inputStyle } />
                <input type="email" placeholder="Your email"     value={ email } onChange={ e => setEmail( e.target.value ) } style={ inputStyle } />
                <button onClick={ doRegister } disabled={ loading } style={ btnStyle( loading ) }>
                    { loading ? 'Registering...' : 'Get Free Access' }
                </button>
            </> }

            { mode === 'login' && <>
                <input type="email" placeholder="Your email" value={ email } onChange={ e => setEmail( e.target.value ) } style={ inputStyle } />
                <button onClick={ doLogin } disabled={ loading } style={ btnStyle( loading ) }>
                    { loading ? 'Logging in...' : 'Log In' }
                </button>
            </> }

            { message && (
                <div style={{ marginTop: 8, fontSize: 12, textAlign: 'center', color: isError ? '#c00' : '#1a6b2f' }}>
                    { message }
                </div>
            ) }

            <p style={{ textAlign: 'center', fontSize: 11, color: '#999', marginTop: 12 }}>
                Powered by{ ' ' }
                <a href="https://rockit-web.in" target="_blank" rel="noreferrer" style={{ color: '#2271b1' }}>
                    rockit-web.in →
                </a>
            </p>
        </div>
    );
}

// ── Main analysis panel ───────────────────────────────────────
function RockItPanel() {
    const cfg  = window.rockitCfg || {};
    const user = cfg.user;
    const pse  = cfg.pse;

    const [ phase,   setPhase   ] = useState( 0 );
    const [ before,  setBefore  ] = useState( null );
    const [ after,   setAfter   ] = useState( null );
    const [ issues,  setIssues  ] = useState( [] );
    const [ fixed,   setFixed   ] = useState( false );
    const [ status,  setStatus  ] = useState( '' );
    const [ loading, setLoading ] = useState( false );
    const [ summary, setSummary ] = useState( null );
    const [ psData,  setPsData  ] = useState( null );

    // Show auth panel if not registered
    if ( ! user ) return <AuthPanel />;

    // ── Scan ─────────────────────────────────────────────────
    function doScan() {
        setLoading( true ); setPhase( 0 ); setFixed( false );
        setSummary( null ); setPsData( null ); setStatus( 'Reading content...' );
        ajaxPost( 'rockit_seo_scan', {}, ( err, res ) => {
            setLoading( false );
            if ( err || ! res.success ) { setStatus( 'Error: ' + ( err || res.data ) ); return; }
            setBefore( res.data );
            setIssues( res.data.issues || [] );
            setPhase( 1 );
            setStatus( 'Before captured — ' + ( res.data.issues || [] ).length + ' issues found.' );
        } );
    }

    // ── Fix All ──────────────────────────────────────────────
    function doFix() {
        setLoading( true ); setPhase( 1 );
        const steps = [
            'Sending to Claude AI...', 'Applying meta fixes...',
            'Generating FAQ schema...', 'Writing focus keyword...',
            'Calculating improvements...',
        ];
        let si = 0;
        const tick = setInterval( () => { if ( si < steps.length ) setStatus( steps[ si++ ] ); }, 1200 );
        ajaxPost( 'rockit_seo_run', { run_type: 'fix' }, ( err, res ) => {
            clearInterval( tick ); setLoading( false );
            if ( err || ! res.success ) { setStatus( 'Error: ' + ( err || res.data ) ); return; }
            setAfter( res.data );
            setIssues( res.data.issues || [] );
            setFixed( true ); setPhase( 2 );
            const sd = res.data.seo_score - ( before ? before.seo_score : 0 );
            const fc = ( res.data.issues || [] ).filter( i => i.fix_applied ).length;
            setSummary( [
                { n: ( sd > 0 ? '+' : '' ) + sd, l: 'SEO pts gained' },
                { n: fc, l: 'Issues fixed' },
            ] );
            setStatus( '✅ ' + ( res.data.message || 'Fixes applied.' ) );
        } );
    }

    // ── PageSpeed ────────────────────────────────────────────
    function doPageSpeed() {
        setLoading( true );
        setStatus( 'Calling Google PageSpeed Insights (~10s)...' );
        ajaxPost( 'rockit_pagespeed', {}, ( err, res ) => {
            setLoading( false );
            if ( err || ! res.success ) { setStatus( 'PageSpeed error: ' + ( err || res.data ) ); return; }
            setPsData( res.data );
            setSummary( [
                { n: res.data.ps_score + '/100', l: 'PageSpeed score' },
                { n: res.data.fixes_count, l: 'Fixes applied' },
            ] );
            setStatus( '✅ PageSpeed: ' + res.data.ps_score + '/100' );
        } );
    }

    // ── Reset ────────────────────────────────────────────────
    function doReset() {
        setPhase( 0 ); setBefore( null ); setAfter( null );
        setIssues( [] ); setFixed( false ); setSummary( null ); setPsData( null ); setStatus( '' );
    }

    function doLogout() { ajaxPost( 'rockit_logout', {}, () => location.reload() ); }

    // ── Shared styles ────────────────────────────────────────
    const sectionLabel = { fontSize: 10, color: '#888', textTransform: 'uppercase', letterSpacing: '.05em', margin: '10px 0 5px' };

    const Btn = ( { onClick, disabled, children, secondary } ) => (
        <button onClick={ onClick } disabled={ disabled } style={{
            background:  secondary ? '#fff' : '#2271b1',
            color:       secondary ? '#333' : '#fff',
            border:      secondary ? '1px solid #ccc' : 'none',
            padding:     secondary ? '6px 11px' : '7px 13px',
            borderRadius: 4, cursor: disabled ? 'not-allowed' : 'pointer',
            fontSize: secondary ? 12 : 13, fontWeight: secondary ? 400 : 600,
            opacity: disabled ? 0.5 : 1,
        }}>
            { children }
        </button>
    );

    return (
        <div style={{ padding: '8px 0', fontFamily: '-apple-system,sans-serif', fontSize: 13 }}>

            {/* User bar */}
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 10 }}>
                <span style={{ fontSize: 11, color: '#888' }}>
                    { user.name } ·{ ' ' }
                    <span style={{ background: '#e8f0fe', color: '#2271b1', fontSize: 10, fontWeight: 600, padding: '1px 5px', borderRadius: 3 }}>FREE</span>
                </span>
                <span>
                    <a href="https://rockit-web.in/pricing" target="_blank" rel="noreferrer"
                       style={{ fontSize: 11, color: '#2271b1', textDecoration: 'none', marginRight: 8 }}>Upgrade</a>
                    <a href="#" onClick={ e => { e.preventDefault(); doLogout(); } }
                       style={{ fontSize: 11, color: '#2271b1', textDecoration: 'none' }}>Log out</a>
                </span>
            </div>

            <PhaseBar phase={ phase } />

            {/* Scores */}
            <div style={ sectionLabel }>Scores</div>
            <div style={{ display: 'grid', gridTemplateColumns: '1fr 38px 1fr', gap: 8, marginBottom: 12 }}>
                <div>
                    <div style={{ fontSize: 10, color: '#888', marginBottom: 3 }}>Before</div>
                    <ScoreBar score={ before?.seo_score } label="SEO + AEO" />
                    { pse && <ScoreBar score={ before?.ps_score || psData?.ps_prev } label="PageSpeed" /> }
                </div>
                <div style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', paddingTop: 16, gap: 3 }}>
                    { before && after && ( () => {
                        const d = after.seo_score - before.seo_score;
                        const p = Math.abs( Math.round( ( d / before.seo_score ) * 100 ) );
                        return <span style={{ fontSize: 11, fontWeight: 700, color: d > 0 ? '#1a6b2f' : '#c00' }}>{ d >= 0 ? '↑' : '↓' }{ p }%</span>;
                    } )() }
                    { pse && psData && psData.ps_prev && ( () => {
                        const d = psData.ps_score - psData.ps_prev;
                        const p = Math.abs( Math.round( ( d / psData.ps_prev ) * 100 ) );
                        return <span style={{ fontSize: 11, fontWeight: 700, color: d > 0 ? '#1a6b2f' : '#c00', marginTop: 40 }}>{ d >= 0 ? '↑' : '↓' }{ p }%</span>;
                    } )() }
                </div>
                <div style={{ opacity: after || psData ? 1 : 0.2, transition: 'opacity .5s' }}>
                    <div style={{ fontSize: 10, color: '#888', marginBottom: 3 }}>After</div>
                    <ScoreBar score={ after?.seo_score } label="SEO + AEO" />
                    { pse && <ScoreBar score={ psData?.ps_score } label="PageSpeed" /> }
                </div>
            </div>

            {/* Key metrics */}
            <div style={ sectionLabel }>Key Metrics</div>
            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 6, marginBottom: 10 }}>
                { [
                    [ 'Word count',          before ? Number( before.word_count ).toLocaleString() : '—' ],
                    [ 'Readability',         before ? before.flesch_score + '/100' : '—' ],
                    [ 'Internal links',      before ? String( before.int_links ) : '—' ],
                    [ 'Images missing alt',  before ? String( before.images_no_alt ) : '—' ],
                    [ 'Meta description',    before ? ( before.has_meta_desc ? 'Present' : 'Missing' ) : '—' ],
                    [ 'H1 heading',          before ? ( before.has_h1 ? 'Present' : 'Missing' ) : '—' ],
                ].map( ( [ l, v ] ) => (
                    <div key={ l } style={{ background: '#f8f9fa', borderRadius: 5, padding: '7px 9px' }}>
                        <div style={{ fontSize: 10, color: '#888', marginBottom: 2 }}>{ l }</div>
                        <div style={{ fontSize: 13, fontWeight: 600 }}>{ v }</div>
                    </div>
                ) ) }
            </div>

            {/* Issues */}
            <div style={ sectionLabel }>Issues</div>
            { issues.length === 0
                ? <p style={{ color: '#aaa', fontSize: 12, padding: '4px 0' }}>{ before ? '✅ No issues found.' : 'Click Scan to begin.' }</p>
                : issues.map( ( iss, i ) => <IssueRow key={ i } issue={ iss } fixed={ fixed } /> )
            }

            {/* PageSpeed details */}
            { psData?.metrics && <>
                <div style={ sectionLabel }>Core Web Vitals</div>
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(3,1fr)', gap: 6, marginBottom: 10 }}>
                    { [
                        [ 'FCP',         psData.metrics.fcp, 's'  ],
                        [ 'LCP',         psData.metrics.lcp, 's'  ],
                        [ 'CLS',         psData.metrics.cls, ''   ],
                        [ 'TBT',         psData.metrics.tbt, 'ms' ],
                        [ 'Speed Index', psData.metrics.si,  's'  ],
                        [ 'TTI',         psData.metrics.tti, 's'  ],
                    ].map( ( [ l, v, u ] ) => (
                        <div key={ l } style={{ background: '#f8f9fa', borderRadius: 5, padding: '7px 9px' }}>
                            <div style={{ fontSize: 10, color: '#888', marginBottom: 2 }}>{ l }</div>
                            <div style={{ fontSize: 13, fontWeight: 600 }}>{ v }{ u }</div>
                        </div>
                    ) ) }
                </div>
                { psData.opportunities?.length > 0 && <>
                    <div style={ sectionLabel }>Opportunities</div>
                    { psData.opportunities.slice( 0, 4 ).map( ( o, i ) => (
                        <div key={ i } style={{ display: 'flex', alignItems: 'flex-start', gap: 6, padding: '4px 0', borderBottom: '1px solid #f5f5f5', fontSize: 12 }}>
                            <span style={{ flexShrink: 0, padding: '2px 5px', borderRadius: 3, fontSize: 10, fontWeight: 700, textTransform: 'uppercase', background: '#fff3cd', color: '#7a4f00' }}>fix</span>
                            <span style={{ flex: 1, lineHeight: 1.4 }}>{ o.title }{ o.savings ? ' (' + o.savings + ')' : '' }</span>
                        </div>
                    ) ) }
                </> }
            </> }

            {/* Fix summary */}
            { summary && (
                <div style={{ border: '1px solid #e0e0e0', borderRadius: 6, padding: '10px 12px', margin: '10px 0' }}>
                    <div style={{ fontSize: 13, fontWeight: 600, marginBottom: 8 }}>Fix summary</div>
                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(2,1fr)', gap: 6 }}>
                        { summary.map( ( c, i ) => (
                            <div key={ i } style={{ background: '#f0faf4', borderRadius: 4, padding: 6, textAlign: 'center' }}>
                                <div style={{ fontSize: 15, fontWeight: 700, color: '#1a6b2f' }}>{ c.n }</div>
                                <div style={{ fontSize: 10, color: '#555', marginTop: 1 }}>{ c.l }</div>
                            </div>
                        ) ) }
                    </div>
                </div>
            ) }

            {/* Status message */}
            { status && (
                <div style={{ fontSize: 12, color: status.startsWith( '✅' ) ? '#1a6b2f' : '#555', margin: '8px 0 4px' }}>
                    { status }
                </div>
            ) }

            {/* Action buttons */}
            <div style={{ display: 'flex', gap: 6, marginTop: 10, flexWrap: 'wrap' }}>
                { ! before
                    ? <Btn onClick={ doScan } disabled={ loading }>{ loading ? '⏳ Scanning...' : '🔍 Scan' }</Btn>
                    : <>
                        { ! fixed && <Btn onClick={ doFix } disabled={ loading }>{ loading ? '⏳ Fixing...' : '⚡ Fix All' }</Btn> }
                        { pse && <Btn onClick={ doPageSpeed } disabled={ loading } secondary>🚀 PageSpeed</Btn> }
                        <Btn onClick={ doReset } secondary>Reset</Btn>
                    </>
                }
            </div>

            {/* Upsell footer */}
            <div style={{ fontSize: 11, color: '#777', marginTop: 10, padding: '6px 8px', background: '#f0f6fc', borderRadius: 4 }}>
                Powered by{ ' ' }
                <a href="https://rockit-web.in" target="_blank" rel="noreferrer" style={{ color: '#2271b1', textDecoration: 'none' }}>rockit-web.in</a>
                { ' · ' }
                <a href="https://rockit-web.in/pricing" target="_blank" rel="noreferrer" style={{ color: '#2271b1', textDecoration: 'none' }}>Upgrade for unlimited</a>
            </div>
        </div>
    );
}

// ── Register the Gutenberg sidebar plugin ─────────────────────
registerPlugin( 'rockit-seo-aeo', {
    render: () => (
        <>
            <PluginSidebarMoreMenuItem target="rockit-seo-aeo-sidebar">
                RockIt SEO & AEO
            </PluginSidebarMoreMenuItem>
            <PluginSidebar
                name="rockit-seo-aeo-sidebar"
                title="RockIt SEO & AEO"
                icon={ <RockItIcon /> }
            >
                <PanelBody>
                    <RockItPanel />
                </PanelBody>
            </PluginSidebar>
        </>
    ),
} );
