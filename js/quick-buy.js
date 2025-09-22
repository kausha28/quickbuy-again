document.addEventListener('DOMContentLoaded', function() {
    // Access the color passed from PHP to JavaScript via wp_localize_script
    var buttonColor = quickBuySettings.buttonColor;

    // Apply the color to the button dynamically
    var button = document.querySelector('.reorder-again-button');
    if (button) {
        button.style.color = buttonColor; // Apply the color to the button text
    }
});
