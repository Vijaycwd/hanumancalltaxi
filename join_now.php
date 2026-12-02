<?php
//if(isset($_POST['submit']))
//{
    $name  = $_POST['name'];
    $email = $_POST['email'];
    $mobile = $_POST['mobile'];
    $vehicle_register = $_POST['vehicle_register'];
    $location = $_POST['location'];
    $carname = $_POST['carname'];
    $subject = 'New Attachment Message Form Hanuman Call Taxi Website';
      $message .= "<table width='500' border='1' cellpadding='0' cellspacing='0' bordercolor='#CCCCCC'>
  <tr>
     <td>
        <table width='500' border='0' cellspacing='0' cellpadding='8'>
           <tr>
              <td colspan='2' bgcolor='#CDD9F5'><strong>New Attachment Enquiry Form</strong></td>
           </tr>
           <tr>
              <td width='168' bgcolor='#FFFFEC'><strong>Name:</strong></td>
              <td width='290' bgcolor='#FFFFEC'> ".$name."</td>
           </tr>
           <tr>
              <td bgcolor='#FFFFDD'><strong>Email:</strong></td>
              <td bgcolor='#FFFFDD'>".$email."</td>
           </tr>
           <tr>
              <td bgcolor='#FFFFDD'><strong>Mobile:</strong></td>
              <td bgcolor='#FFFFDD'>".$mobile."</td>
           </tr>
           <tr>
              <td bgcolor='#FFFFEC'><strong>Vehicle Registration Number: </strong></td>
              <td bgcolor='#FFFFEC'>".$vehicle_register."</td>
           </tr>
           <tr>
              <td bgcolor='#FFFFEC'><strong>Location: </strong></td>
              <td bgcolor='#FFFFEC'>".$location."</td>
           </tr>
           <tr>
              <td bgcolor='#FFFFEC'><strong>Vehicle Name: </strong></td>
              <td bgcolor='#FFFFEC'>".$carname."</td>
           </tr>
        </table>
     </td>
  </tr>
</table>";
   $to = 'info@hanumancalltaxi.com';
   $headers = "MIME-Version: 1.0" . "\r\n";
   $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
   $headers .= 'From: <info@hanumancalltaxi.com>' . "\r\n";
   $send = mail($to,$subject,$message,$headers);
   if (($send)){
      echo '<script>window.alert("Thank you Message Sent Successfully, We Will reach you soon");window.location.href="index.html";</script>';
   }else{
      echo '<script>window.alert("Unsuccessful Please Try Again");window.location.href="index.html";</script>';
   }
?>