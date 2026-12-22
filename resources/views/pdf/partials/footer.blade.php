<div class="footer">
    <table>
        <tr>
            <td>{{ $sender->footer_text }}</td>
            @if (($showIban ?? false) && $iban !== '')
                <td class="iban"><span class="label">IBAN</span>&nbsp;&nbsp;<span class="mono" style="color:#121212">{{ $iban }}</span></td>
            @endif
        </tr>
    </table>
</div>
