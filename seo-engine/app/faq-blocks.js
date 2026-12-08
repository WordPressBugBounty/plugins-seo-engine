// "Use as FAQ" toggle on the core Details and Accordion blocks (SEO Engine). Plain JS on purpose: no build step.
// The questions and answers then go into the page's FAQPage schema.
( function( wp ) {
  const { createElement: el, Fragment } = wp.element;
  const { addFilter } = wp.hooks;
  const { createHigherOrderComponent } = wp.compose;
  const { InspectorControls } = wp.blockEditor;
  const { PanelBody, ToggleControl } = wp.components;
  const { __ } = wp.i18n;
  const ATTRIBUTE = 'mwseoFaq';
  const BLOCKS = [ 'core/details', 'core/accordion' ];

  addFilter( 'blocks.registerBlockType', 'mwseo/faq-attribute', ( settings, name ) => {
    if ( !BLOCKS.includes( name ) ) {
      return settings;
    }
    return Object.assign( {}, settings, {
      attributes: Object.assign( {}, settings.attributes, { [ ATTRIBUTE ]: { type: 'boolean', default: false } } ),
    } );
  } );

  const withFaqToggle = createHigherOrderComponent( ( BlockEdit ) => ( props ) => {
    if ( !BLOCKS.includes( props.name ) ) {
      return el( BlockEdit, props );
    }
    const help = props.name === 'core/accordion'
      ? __( 'Each item becomes a question in the FAQ schema of this page.', 'seo-engine' )
      : __( 'The summary becomes a question in the FAQ schema of this page, the content its answer.', 'seo-engine' );
    return el( Fragment, null,
      el( BlockEdit, props ),
      el( InspectorControls, null,
        el( PanelBody, { title: __( 'SEO Engine', 'seo-engine' ), initialOpen: true },
          el( ToggleControl, {
            label: __( 'Use as FAQ', 'seo-engine' ),
            help: help,
            checked: !!props.attributes[ ATTRIBUTE ],
            onChange: ( value ) => props.setAttributes( { [ ATTRIBUTE ]: value } ),
          } )
        )
      )
    );
  }, 'withMwseoFaqToggle' );

  addFilter( 'editor.BlockEdit', 'mwseo/faq-toggle', withFaqToggle );
} )( window.wp );
